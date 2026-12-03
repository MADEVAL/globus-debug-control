<?php
/**
 * GLOBUS Debug Control - Cron Viewer
 *
 * Renders a table of all scheduled WP-Cron events with summary, notices,
 * callback info, and per-task run/delete actions.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders WordPress cron job schedule information.
 *
 * @package GlobusDebugControl
 */
final class GDC_Cron_Viewer {

	private const NONCE_SOURCES = 'gdc_cron_sources';
	private const NONCE_RUN     = 'gdc_cron_run';
	private const NONCE_DELETE  = 'gdc_cron_delete';
	private const NONCE_BULK    = 'gdc_cron_bulk_delete';

	/** CSV export. */
	private const CSV_VAR   = 'cron_csv';
	private const CSV_NONCE = 'gdc_cron_csv';

	// -------------------------------------------------------------------------
	// Render
	// -------------------------------------------------------------------------

	/**
	 * Returns the nonced CSV export URL.
	 *
	 * @return string
	 */
	public static function csv_url(): string {
		return wp_nonce_url(
			GDC_UI::module_url( 'cron', array( self::CSV_VAR => '1' ) ),
			self::CSV_NONCE
		);
	}

	/**
	 * Returns the CSV export button for the shared page header.
	 *
	 * Export sits next to Settings instead of floating above the table.
	 *
	 * @return string Escaped button markup, or an empty string when there is nothing to export.
	 */
	public static function page_actions(): string {
		if ( empty( self::get_cron_events() ) ) {
			return '';
		}

		return '<a class="gdc-btn gdc-btn--surface" href="' . esc_url( self::csv_url() ) . '">'
			. GDC_UI::icon( 'cloud-download' )
			. esc_html__( 'Export CSV', 'globus-debug-control' )
			. '</a>';
	}

	/**
	 * Builds a CSV document from cron events.
	 *
	 * @param array<int, array<string, mixed>> $events Output of get_cron_events().
	 * @return string CSV data with a header row.
	 */
	public static function build_csv( array $events ): string {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory CSV buffer.

		if ( false === $handle ) {
			return '';
		}

		fputcsv( $handle, array( 'Hook', 'Next run (UTC)', 'Schedule', 'Interval (s)', 'Args', 'Orphan' ), ',', '"', '\\' );

		foreach ( $events as $event ) {
			fputcsv(
				$handle,
				array(
					(string) ( $event['hook'] ?? '' ),
					gmdate( 'Y-m-d H:i:s', (int) ( $event['timestamp'] ?? 0 ) ),
					(string) ( $event['schedule'] ?? '' ),
					(string) (int) ( $event['interval'] ?? 0 ),
					(string) wp_json_encode( $event['args'] ?? array() ),
					! empty( $event['orphan'] ) ? 'yes' : 'no',
				),
				',',
				'"',
				'\\'
			);
		}

		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return $csv;
	}

	/**
	 * Streams the cron event list as a CSV download.
	 */
	public static function handle_csv_action(): void {
		if ( ! isset( $_GET[ self::CSV_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
			return;
		}

		check_admin_referer( self::CSV_NONCE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'globus-debug-control' ) );
		}

		$csv = self::build_csv( self::get_cron_events() );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="cron-events-' . gmdate( 'Ymd-His' ) . '.csv"' );
		header( 'Content-Length: ' . strlen( $csv ) );
		header( 'Pragma: no-cache' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV export, escaped by fputcsv.
		exit;
	}

	/**
	 * Outputs the complete cron-viewer HTML: summary, notices, and events table.
	 */
	public static function render(): void {
		$crons        = self::get_cron_events();
		$summary      = self::get_cron_summary();
		$notices      = self::get_cron_notices( $crons, $summary );
		$runs_by_hook = GDC_Cron_Log::last_run_by_hook();
		?>
		<div class="gdc-cron-viewer">

			<?php self::render_summary( $summary, $crons ); ?>

			<?php if ( ! empty( $notices ) ) : ?>
				<div class="gdc-cron-notices gdc-mb-3h">
					<?php foreach ( $notices as $notice ) : ?>
						<?php
						$gdc_variant = 'warning';
						if ( 'error' === $notice['type'] ) {
							$gdc_variant = 'danger';
						} elseif ( 'success' === $notice['type'] ) {
							$gdc_variant = 'success';
						} elseif ( 'info' === $notice['type'] ) {
							$gdc_variant = 'info';
						}
						?>
						<div class="gdc-alert gdc-alert--<?php echo esc_attr( $gdc_variant ); ?> gdc-cron-notice gdc-mb-2">
							<?php echo esc_html( $notice['message'] ); ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( empty( $crons ) ) : ?>
				<?php echo GDC_UI::empty_state( __( 'No scheduled cron events found.', 'globus-debug-control' ), 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
			<?php else : ?>
				<script>var gdcCron=
				<?php
				echo wp_json_encode(
					array(
						'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
						'nonce'       => wp_create_nonce( self::NONCE_SOURCES ),
						'nonceRun'    => wp_create_nonce( self::NONCE_RUN ),
						'nonceDelete' => wp_create_nonce( self::NONCE_DELETE ),
						'nonceBulk'   => wp_create_nonce( self::NONCE_BULK ),
						'i18n'        => array(
							'running'       => __( 'Running…', 'globus-debug-control' ),
							'deleting'      => __( 'Deleting…', 'globus-debug-control' ),
							'deleted'       => __( 'Deleted', 'globus-debug-control' ),
							'runOk'         => __( 'Triggered', 'globus-debug-control' ),
							'error'         => __( 'Error', 'globus-debug-control' ),
							'confirmDelete' => __( 'Delete this scheduled event?', 'globus-debug-control' ),
							'confirmBulk'   => __( 'Delete all orphaned scheduled events?', 'globus-debug-control' ),
						),
					)
				);
				?>
				;</script>

				<?php if ( $summary['orphans'] > 0 ) : ?>
					<div class="gdc-bulkbar" role="status">
						<?php echo GDC_UI::icon( 'warning', 'gdc-ico--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<span class="gdc-bulkbar-count"><?php echo esc_html( (string) $summary['orphans'] ); ?></span>
						<span><?php esc_html_e( 'orphaned hooks have no callback.', 'globus-debug-control' ); ?></span>
						<button type="button" id="gdc-cron-bulk-delete" class="gdc-btn gdc-btn--sm gdc-btn--danger gdc-ml-auto">
							<?php echo GDC_UI::icon( 'trash', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							<?php esc_html_e( 'Delete orphaned', 'globus-debug-control' ); ?>
						</button>
					</div>
				<?php endif; ?>

				<div class="gdc-fs-xs gdc-dim gdc-mb-2">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: number of scheduled cron events */
							_n( '%s scheduled event', '%s scheduled events', count( $crons ), 'globus-debug-control' ),
							number_format_i18n( count( $crons ) )
						)
					);
					?>
				</div>

				<div class="gdc-card">
					<div class="gdc-table-wrap">
						<table class="gdc-table gdc-cron-table gdc-table--wide">
							<thead>
								<tr>
									<th scope="col" class="gdc-col-when"><?php esc_html_e( 'Due', 'globus-debug-control' ); ?></th>
									<th scope="col" class="gdc-col-hook"><?php esc_html_e( 'Hook / Source', 'globus-debug-control' ); ?></th>
									<th scope="col" class="gdc-col-schedule"><?php esc_html_e( 'Schedule', 'globus-debug-control' ); ?></th>
									<th scope="col" class="gdc-col-actions"><?php esc_html_e( 'Actions', 'globus-debug-control' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $crons as $event ) : ?>
									<?php
									$overdue_class = $event['overdue'] ? 'gdc-cron-overdue' : '';
									$orphan_class  = $event['orphan'] ? 'gdc-cron-orphan' : '';
									$row_class     = trim( $overdue_class . ' ' . $orphan_class );
									?>
									<tr class="<?php echo esc_attr( $row_class ); ?>"
										data-hook="<?php echo esc_attr( $event['hook'] ); ?>"
										data-ts="<?php echo esc_attr( (string) $event['timestamp'] ); ?>">
										<td class="gdc-col-when">
											<span class="gdc-fw-semibold <?php echo $event['overdue'] ? 'gdc-tx-amber' : ''; ?>">
												<?php echo esc_html( self::human_time_diff( $event['timestamp'] ) ); ?>
											</span>
											<div class="gdc-fs-2xs gdc-dim gdc-mono"><?php echo esc_html( gmdate( 'Y-m-d H:i:s', $event['timestamp'] ) ); ?></div>
											<?php if ( $event['overdue'] ) : ?>
												<span class="gdc-chip gdc-chip--amber"><?php esc_html_e( 'overdue', 'globus-debug-control' ); ?></span>
											<?php endif; ?>
											<?php
											if ( isset( $runs_by_hook[ $event['hook'] ] ) ) {
												echo self::last_run_badge( $runs_by_hook[ $event['hook'] ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
											}
											?>
										</td>
										<td class="gdc-col-hook">
											<div class="gdc-row gdc-g-1h gdc-row--wrap">
												<code class="gdc-cron-hook-name"><?php echo esc_html( $event['hook'] ); ?></code>
												<?php if ( $event['orphan'] ) : ?>
													<span class="gdc-chip gdc-chip--red gdc-badge-orphan" title="<?php esc_attr_e( 'No callback registered and hook not found in plugin files', 'globus-debug-control' ); ?>">
														<?php esc_html_e( 'orphan', 'globus-debug-control' ); ?>
													</span>
												<?php endif; ?>
												<?php if ( ! empty( $event['instances'] ) && $event['instances'] > 1 ) : ?>
													<span class="gdc-chip" title="<?php esc_attr_e( 'Multiple scheduled instances of this hook', 'globus-debug-control' ); ?>">
														&times;<?php echo esc_html( (string) $event['instances'] ); ?>
													</span>
												<?php endif; ?>
												<?php if ( ! empty( $event['args'] ) ) : ?>
													<span class="gdc-chip" title="<?php echo esc_attr( wp_json_encode( $event['args'] ) ); ?>">
														<?php esc_html_e( 'args', 'globus-debug-control' ); ?>
													</span>
												<?php endif; ?>
												<?php if ( ! empty( $event['callbacks'] ) ) : ?>
													<button type="button" class="gdc-link gdc-cron-cb-toggle" aria-expanded="false" title="<?php esc_attr_e( 'Show callbacks', 'globus-debug-control' ); ?>">
														<?php echo GDC_UI::icon( 'chevrons-down-up', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
														<span class="screen-reader-text"><?php esc_html_e( 'Show callbacks', 'globus-debug-control' ); ?></span>
													</button>
												<?php endif; ?>
											</div>

											<?php if ( ! empty( $event['callbacks'] ) ) : ?>
												<ul class="gdc-cron-callbacks" hidden>
													<?php foreach ( $event['callbacks'] as $cb_label ) : ?>
														<li><code class="gdc-cron-cb"><?php echo esc_html( $cb_label ); ?></code></li>
													<?php endforeach; ?>
												</ul>
											<?php endif; ?>

											<div class="gdc-row gdc-g-2 gdc-mt-1h">
												<span class="gdc-cron-source gdc-fs-2xs gdc-dim" data-hook="<?php echo esc_attr( $event['hook'] ); ?>">
													<span class="spinner is-active"></span>
												</span>
											</div>
										</td>
										<td class="gdc-col-schedule">
											<?php if ( ! empty( $event['schedule'] ) ) : ?>
												<span class="gdc-chip gdc-chip--blue"><?php echo esc_html( $event['schedule'] ); ?></span>
												<?php if ( ! empty( $event['interval'] ) ) : ?>
													<div class="gdc-fs-2xs gdc-dim gdc-mt-1h"><?php echo esc_html( self::interval_label( $event['interval'] ) ); ?></div>
												<?php endif; ?>
											<?php else : ?>
												<span class="gdc-dim gdc-fs-xs"><?php esc_html_e( 'one-time', 'globus-debug-control' ); ?></span>
											<?php endif; ?>
										</td>
										<td class="gdc-col-actions gdc-cron-actions">
											<button type="button"
												class="gdc-btn gdc-btn--sm gdc-btn--icon gdc-cron-run"
												title="<?php echo esc_attr( sprintf( /* translators: %s: cron hook name */ __( 'Trigger now: %s', 'globus-debug-control' ), $event['hook'] ) ); ?>"
												aria-label="<?php echo esc_attr( sprintf( /* translators: %s: cron hook name */ __( 'Trigger now: %s', 'globus-debug-control' ), $event['hook'] ) ); ?>"
												data-hook="<?php echo esc_attr( $event['hook'] ); ?>"
												data-ts="<?php echo esc_attr( (string) $event['timestamp'] ); ?>"
												data-args="<?php echo esc_attr( wp_json_encode( $event['args'] ) ); ?>">
												<?php echo GDC_UI::icon( 'play', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
											</button>
											<button type="button"
												class="gdc-btn gdc-btn--sm gdc-btn--icon gdc-btn--danger gdc-cron-delete"
												title="<?php echo esc_attr( sprintf( /* translators: %s: cron hook name */ __( 'Delete event: %s', 'globus-debug-control' ), $event['hook'] ) ); ?>"
												aria-label="<?php echo esc_attr( sprintf( /* translators: %s: cron hook name */ __( 'Delete event: %s', 'globus-debug-control' ), $event['hook'] ) ); ?>"
												data-hook="<?php echo esc_attr( $event['hook'] ); ?>"
												data-ts="<?php echo esc_attr( (string) $event['timestamp'] ); ?>"
												data-args="<?php echo esc_attr( wp_json_encode( $event['args'] ) ); ?>">
												<?php echo GDC_UI::icon( 'trash', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			<?php endif; ?>

			<?php self::render_run_log(); ?>
		</div>
		<?php
	}

	/**
	 * Renders the last-run badge shown under a scheduled event's due time.
	 *
	 * @param array<string, mixed> $entry Most recent run log entry for the hook.
	 * @return string Escaped HTML.
	 */
	private static function last_run_badge( array $entry ): string {
		$status = (string) ( $entry['status'] ?? 'ok' );
		$tone   = 'ok' === $status ? 'green' : ( 'fatal' === $status ? 'red' : 'amber' );
		$ago    = human_time_diff( (int) ( $entry['ts'] ?? time() ), time() );

		return '<span class="gdc-chip gdc-chip--' . esc_attr( $tone ) . ' gdc-run-badge" title="'
			. esc_attr__( 'Last recorded run', 'globus-debug-control' ) . '">'
			. esc_html(
				sprintf(
					/* translators: 1: human time difference, 2: run status */
					__( 'ran %1$s ago · %2$s', 'globus-debug-control' ),
					$ago,
					$status
				)
			)
			. '</span>';
	}

	/**
	 * Renders the captured cron run log section.
	 */
	private static function render_run_log(): void {
		$capturing = GDC_Cron_Log::is_capturing();
		$log       = GDC_Cron_Log::get_log();
		?>
		<script>var gdcCronLog=
		<?php
		echo wp_json_encode(
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonceClear'   => wp_create_nonce( 'gdc_cron_log_clear' ),
				'nonceToggle'  => wp_create_nonce( 'gdc_cron_log_toggle' ),
				'confirmClear' => __( 'Clear the captured cron run log?', 'globus-debug-control' ),
			)
		);
		?>
		;</script>

		<div class="gdc-cron-runs gdc-mt-3h">
			<div class="gdc-card gdc-card-pad gdc-mb-3h gdc-workbench">
				<div class="gdc-section-head gdc-mb-0">
					<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'Cron run log', 'globus-debug-control' ); ?></h2>
					<div class="gdc-workbench-actions">
						<?php echo GDC_UI::status_chip( $capturing, __( 'Recording', 'globus-debug-control' ), __( 'Paused', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
						<button type="button" id="gdc-cron-log-toggle" class="gdc-btn <?php echo $capturing ? 'gdc-btn--surface' : 'gdc-btn--pri'; ?>" data-capturing="<?php echo $capturing ? '1' : '0'; ?>">
							<?php echo GDC_UI::icon( $capturing ? 'stop' : 'play', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							<?php echo $capturing ? esc_html__( 'Stop recording', 'globus-debug-control' ) : esc_html__( 'Start recording', 'globus-debug-control' ); ?>
						</button>
						<?php if ( ! empty( $log ) ) : ?>
							<button type="button" id="gdc-cron-log-clear" class="gdc-btn gdc-btn--danger">
								<?php echo GDC_UI::icon( 'trash', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
								<?php esc_html_e( 'Clear log', 'globus-debug-control' ); ?>
							</button>
						<?php endif; ?>
					</div>
				</div>
				<p class="gdc-field-desc">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: maximum number of runs kept */
							__( 'Duration, fatal errors and the HTTP and mail calls of each event. Stored in a transient and capped at %s runs.', 'globus-debug-control' ),
							number_format_i18n( GDC_Cron_Log::max_entries() )
						)
					);
					?>
				</p>
			</div>

			<?php if ( empty( $log ) ) : ?>
				<div class="gdc-empty-state">
					<?php
					$gdc_empty = $capturing
						? __( 'No cron runs recorded yet. Runs appear after the next WP-Cron execution, or when you trigger an event with the Run now button.', 'globus-debug-control' )
						: __( 'Run logging is paused. Start recording to capture duration, errors, HTTP and mail for each event.', 'globus-debug-control' );

					echo GDC_UI::empty_state( $gdc_empty, 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
					?>
				</div>
			<?php else : ?>
				<div class="gdc-card">
					<div class="gdc-table-wrap">
						<table class="gdc-table gdc-runs-table">
							<thead>
								<tr>
									<th class="gdc-col-time"><?php esc_html_e( 'Time', 'globus-debug-control' ); ?></th>
									<th><?php esc_html_e( 'Event', 'globus-debug-control' ); ?></th>
									<th class="gdc-col-duration"><?php esc_html_e( 'Duration', 'globus-debug-control' ); ?></th>
									<th class="gdc-col-count"><?php esc_html_e( 'HTTP', 'globus-debug-control' ); ?></th>
									<th class="gdc-col-count"><?php esc_html_e( 'Mail', 'globus-debug-control' ); ?></th>
									<th class="gdc-col-status"><?php esc_html_e( 'Status', 'globus-debug-control' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $log as $entry ) : ?>
									<?php
									$gdc_status = (string) ( $entry['status'] ?? 'ok' );
									$gdc_failed = 'ok' !== $gdc_status;
									?>
									<tr class="<?php echo $gdc_failed ? 'gdc-run-failed' : ''; ?>">
										<td class="gdc-mono gdc-fs-2xs gdc-nowrap" title="<?php echo esc_attr( gmdate( 'Y-m-d H:i:s', (int) ( $entry['ts'] ?? 0 ) ) ); ?>"><?php echo esc_html( gmdate( 'H:i:s', (int) ( $entry['ts'] ?? 0 ) ) ); ?></td>
										<td>
											<div class="gdc-row gdc-g-1h gdc-row--wrap">
												<code class="gdc-fs-2xs"><?php echo esc_html( (string) ( $entry['hook'] ?? '' ) ); ?></code>
												<?php if ( 'manual' === ( $entry['source'] ?? '' ) ) : ?>
													<?php echo GDC_UI::chip( __( 'manual', 'globus-debug-control' ), 'blue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
												<?php endif; ?>
											</div>
											<?php if ( $gdc_failed && ! empty( $entry['error'] ) ) : ?>
												<div class="gdc-run-error gdc-mono gdc-fs-2xs gdc-tx-red"><?php echo esc_html( (string) $entry['error'] ); ?></div>
											<?php endif; ?>
										</td>
										<td class="gdc-mono gdc-fs-2xs gdc-nowrap"><?php echo esc_html( number_format_i18n( (float) ( $entry['duration'] ?? 0 ), 3 ) . 's' ); ?></td>
										<td class="gdc-mono gdc-fs-2xs"><?php echo self::run_count_cell( (int) ( $entry['http'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?></td>
										<td class="gdc-mono gdc-fs-2xs"><?php echo self::run_count_cell( (int) ( $entry['mail'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?></td>
										<td><?php echo self::run_status_chip( $gdc_status ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Returns the status chip for a run log entry.
	 *
	 * @param string $status 'ok', 'fatal' or 'stopped'.
	 * @return string Escaped HTML.
	 */
	private static function run_status_chip( string $status ): string {
		if ( 'ok' === $status ) {
			return GDC_UI::chip( __( 'ok', 'globus-debug-control' ), 'green' );
		}

		if ( 'fatal' === $status ) {
			return GDC_UI::chip( __( 'fatal', 'globus-debug-control' ), 'red' );
		}

		return GDC_UI::chip( __( 'stopped', 'globus-debug-control' ), 'amber' );
	}

	/**
	 * Returns a run log counter cell: the number, or a muted dash for zero.
	 *
	 * @param int $value Counter value.
	 * @return string Escaped HTML.
	 */
	private static function run_count_cell( int $value ): string {
		if ( $value < 1 ) {
			return '<span class="gdc-dim">&mdash;</span>';
		}

		return esc_html( (string) $value );
	}

	/**
	 * Renders the summary cards strip above the table.
	 *
	 * @param array<string, mixed>             $summary Output of get_cron_summary().
	 * @param array<int, array<string, mixed>> $crons   Cron events list.
	 */
	private static function render_summary( array $summary, array $crons ): void {
		$cards = array();

		$cards[] = array(
			'label' => 'WP-Cron',
			'value' => $summary['cron_disabled']
				? __( 'Disabled', 'globus-debug-control' )
				: ( $summary['alternate_cron'] ? __( 'Alternate', 'globus-debug-control' ) : __( 'Enabled', 'globus-debug-control' ) ),
			'sub'   => __( 'Scheduler', 'globus-debug-control' ),
			'icon'  => $summary['cron_disabled'] ? 'stop' : 'check',
			'tone'  => $summary['cron_disabled'] ? 'amber' : 'green',
		);

		$cards[] = array(
			'label' => __( 'Events', 'globus-debug-control' ),
			'value' => number_format_i18n( count( $crons ) ),
			'sub'   => __( 'Scheduled', 'globus-debug-control' ),
			'icon'  => 'clock',
			'tone'  => 'blue',
		);

		if ( $summary['overdue'] > 0 ) {
			$cards[] = array(
				'label' => __( 'Overdue', 'globus-debug-control' ),
				'value' => number_format_i18n( (int) $summary['overdue'] ),
				'sub'   => __( 'Late events', 'globus-debug-control' ),
				'icon'  => 'warning',
				'tone'  => 'amber',
			);
		}

		if ( $summary['orphans'] > 0 ) {
			$cards[] = array(
				'label' => __( 'Orphaned', 'globus-debug-control' ),
				'value' => number_format_i18n( (int) $summary['orphans'] ),
				'sub'   => __( 'No callback', 'globus-debug-control' ),
				'icon'  => 'alert',
				'tone'  => 'red',
			);
		}

		if ( $summary['stuck_cron'] ) {
			$cards[] = array(
				'label' => __( 'Cron lock', 'globus-debug-control' ),
				'value' => __( 'Stuck', 'globus-debug-control' ),
				'sub'   => __( 'A cron run is in progress', 'globus-debug-control' ),
				'icon'  => 'lock',
				'tone'  => 'red',
			);
		}

		if ( null !== $summary['next_event'] ) {
			$gdc_next_ts = (int) $summary['next_event'];
			$gdc_is_late = $gdc_next_ts < time();

			$cards[] = array(
				'label' => $gdc_is_late ? __( 'Oldest overdue', 'globus-debug-control' ) : __( 'Next run', 'globus-debug-control' ),
				'value' => self::human_time_diff( $gdc_next_ts ),
				'sub'   => gmdate( 'Y-m-d H:i', $gdc_next_ts ),
				'icon'  => $gdc_is_late ? 'warning' : 'play',
				'tone'  => $gdc_is_late ? 'amber' : 'blue',
			);
		}
		?>
		<div class="gdc-cron-summary gdc-grid gdc-cron-summary--fit gdc-mb-3h">
			<?php foreach ( $cards as $card ) : ?>
				<div class="gdc-card gdc-kpi">
					<div class="gdc-row gdc-row--between">
						<span class="gdc-kpi-label"><?php echo esc_html( (string) $card['label'] ); ?></span>
						<span class="<?php echo esc_attr( 'gdc-tx-' . (string) $card['tone'] ); ?>">
							<?php echo GDC_UI::icon( (string) $card['icon'], 'gdc-ico--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						</span>
					</div>
					<div class="gdc-kpi-n"><span class="gdc-stat gdc-stat--sm"><?php echo esc_html( (string) $card['value'] ); ?></span></div>
					<div class="gdc-kpi-sub"><?php echo esc_html( (string) $card['sub'] ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Data methods
	// -------------------------------------------------------------------------

	/**
	 * Returns a sorted, normalised list of all scheduled cron events.
	 *
	 * Each event array includes:
	 *   - timestamp, hook, schedule, interval, args (standard)
	 *   - overdue    bool  - event is more than 60 s past its scheduled time
	 *   - orphan     bool  - no registered callback AND hook not found in files
	 *   - callbacks  string[] - human-readable callable labels from $wp_filter
	 *   - instances  int   - number of scheduled instances of this hook (deduped key = hook+args)
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_cron_events(): array {
		global $wp_filter;

		$crons = _get_cron_array();

		if ( empty( $crons ) || ! is_array( $crons ) ) {
			return array();
		}

		// Count instances per hook+args so the table can show ×N badges for
		// genuinely duplicated events, not for distinct argument sets.
		$instance_counts = array();
		foreach ( $crons as $hooks ) {
			foreach ( $hooks as $hook => $hook_events ) {
				foreach ( $hook_events as $event ) {
					$args                             = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
					$instance_key                     = $hook . '|' . md5( (string) wp_json_encode( $args ) );
					$instance_counts[ $instance_key ] = ( $instance_counts[ $instance_key ] ?? 0 ) + 1;
				}
			}
		}

		$events = array();
		$now    = time();

		foreach ( $crons as $timestamp => $hooks ) {
			foreach ( $hooks as $hook => $hook_events ) {
				foreach ( $hook_events as $event ) {
					$callbacks    = self::collect_callbacks( $hook );
					$args         = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
					$instance_key = $hook . '|' . md5( (string) wp_json_encode( $args ) );
					$has_cb       = ! empty( $callbacks ) || ! empty( $wp_filter[ $hook ] );
					$in_files     = $has_cb ? true : self::hook_exists_in_files( $hook );

					$events[] = array(
						'timestamp' => (int) $timestamp,
						'hook'      => (string) $hook,
						'schedule'  => isset( $event['schedule'] ) ? (string) $event['schedule'] : '',
						'interval'  => isset( $event['interval'] ) ? (int) $event['interval'] : 0,
						'args'      => $args,
						'overdue'   => (int) $timestamp < $now - 60,
						'orphan'    => ! $has_cb && ! $in_files,
						'callbacks' => $callbacks,
						'instances' => $instance_counts[ $instance_key ] ?? 1,
					);
				}
			}
		}

		usort(
			$events,
			static function ( array $a, array $b ): int {
				return $a['timestamp'] - $b['timestamp'];
			}
		);

		return $events;
	}

	/**
	 * Returns an aggregated summary of the WP-Cron system state.
	 *
	 * @return array{
	 *   cron_disabled: bool,
	 *   alternate_cron: bool,
	 *   unique_hooks: int,
	 *   overdue: int,
	 *   orphans: int,
	 *   duplicates: int,
	 *   stuck_cron: bool,
	 *   next_event: int|null
	 * }
	 */
	public static function get_cron_summary(): array {
		$crons = _get_cron_array();

		$unique_hooks    = array();
		$overdue         = 0;
		$orphans         = 0;
		$duplicates      = 0;
		$instance_counts = array();
		$now             = time();
		$next_ts         = null;

		if ( is_array( $crons ) ) {
			foreach ( $crons as $timestamp => $hooks ) {
				if ( null === $next_ts || (int) $timestamp < $next_ts ) {
					$next_ts = (int) $timestamp;
				}
				foreach ( $hooks as $hook => $hook_events ) {
					$unique_hooks[ $hook ] = true;
					$cnt                   = count( $hook_events );
					if ( (int) $timestamp < $now - 60 ) {
						$overdue += $cnt;
					}

					foreach ( $hook_events as $event ) {
						$args                             = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
						$instance_key                     = $hook . '|' . md5( (string) wp_json_encode( $args ) );
						$instance_counts[ $instance_key ] = ( $instance_counts[ $instance_key ] ?? 0 ) + 1;
					}
				}
			}

			// Orphan + duplicate pass (needs full list).
			global $wp_filter;
			foreach ( array_keys( $unique_hooks ) as $hook ) {
				if ( empty( $wp_filter[ $hook ] ) && ! self::hook_exists_in_files( $hook ) ) {
					++$orphans;
				}
			}

			foreach ( $instance_counts as $count ) {
				if ( $count > 1 ) {
					++$duplicates;
				}
			}
		}

		// Detect stuck cron lock: transient older than 10 minutes.
		$doing_cron = get_transient( 'doing_cron' );
		$stuck      = false !== $doing_cron && ( $now - (float) $doing_cron ) > 600;

		return array(
			'cron_disabled'  => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'alternate_cron' => defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON,
			'unique_hooks'   => count( $unique_hooks ),
			'overdue'        => $overdue,
			'orphans'        => $orphans,
			'duplicates'     => $duplicates,
			'stuck_cron'     => $stuck,
			'next_event'     => $next_ts,
		);
	}

	/**
	 * Returns an array of actionable notice descriptors based on cron state.
	 *
	 * @param array<int, array<string, mixed>> $events  Output of get_cron_events().
	 * @param array<string, mixed>             $summary Output of get_cron_summary().
	 * @return array<int, array{type: string, icon: string, message: string}>
	 */
	public static function get_cron_notices( array $events, array $summary ): array {
		$notices = array();

		if ( $summary['cron_disabled'] ) {
			$notices[] = array(
				'type'    => 'warning',
				'icon'    => 'warning',
				'message' => __( 'DISABLE_WP_CRON is true - WP-Cron will not fire automatically on page load. Make sure a real system cron job is configured.', 'globus-debug-control' ),
			);
		}

		if ( $summary['alternate_cron'] ) {
			$notices[] = array(
				'type'    => 'info',
				'icon'    => 'info',
				'message' => __( 'ALTERNATE_WP_CRON is true - cron runs via a redirect instead of a non-blocking HTTP call.', 'globus-debug-control' ),
			);
		}

		if ( $summary['stuck_cron'] ) {
			$notices[] = array(
				'type'    => 'error',
				'icon'    => 'lock',
				'message' => __( 'The doing_cron transient is older than 10 minutes - WP-Cron appears to be stuck. Consider clearing it.', 'globus-debug-control' ),
			);
		}

		if ( $summary['orphans'] > 0 ) {
			$notices[] = array(
				'type'    => 'warning',
				'icon'    => 'dismiss',
				'message' => sprintf(
					/* translators: %d: number of orphaned hooks */
					_n(
						'%d orphaned cron hook found - its plugin may have been deactivated without cleaning up.',
						'%d orphaned cron hooks found - their plugins may have been deactivated without cleaning up.',
						$summary['orphans'],
						'globus-debug-control'
					),
					$summary['orphans']
				),
			);
		}

		if ( $summary['duplicates'] > 0 ) {
			$notices[] = array(
				'type'    => 'warning',
				'icon'    => 'warning',
				'message' => sprintf(
					/* translators: %d: number of duplicated hooks */
					_n(
						'%d hook has multiple scheduled instances.',
						'%d hooks have multiple scheduled instances.',
						$summary['duplicates'],
						'globus-debug-control'
					),
					$summary['duplicates']
				),
			);
		}

		// Detect hooks that run more often than every minute.
		foreach ( $events as $event ) {
			if ( ! empty( $event['interval'] ) && $event['interval'] < 60 ) {
				$notices[] = array(
					'type'    => 'info',
					'icon'    => 'performance',
					'message' => sprintf(
						/* translators: %s: hook name */
						__( '"%s" is scheduled with an interval shorter than 1 minute.', 'globus-debug-control' ),
						$event['hook']
					),
				);
				break; // one notice is enough - let the table show the rest.
			}
		}

		return $notices;
	}

	/**
	 * Returns true when no callback is registered and the hook name is absent
	 * from plugin, theme and core files.
	 *
	 * @param string $hook Hook name.
	 * @return bool
	 */
	public static function is_orphan_hook( string $hook ): bool {
		global $wp_filter;

		if ( ! empty( $wp_filter[ $hook ] ) ) {
			return false;
		}

		return ! self::hook_exists_in_files( $hook );
	}

	/**
	 * Returns true when the hook has a scheduled event, regardless of timestamp.
	 *
	 * @param string $hook Hook name.
	 * @return bool
	 */
	private static function hook_is_scheduled( string $hook ): bool {
		$crons = _get_cron_array();

		if ( ! is_array( $crons ) ) {
			return false;
		}

		foreach ( $crons as $hooks ) {
			if ( is_array( $hooks ) && isset( $hooks[ $hook ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns human-readable callback labels for a given hook from $wp_filter.
	 *
	 * @param string $hook Hook name.
	 * @return string[]
	 */
	public static function collect_callbacks( string $hook ): array {
		global $wp_filter;

		if ( empty( $wp_filter[ $hook ] ) ) {
			return array();
		}

		$filter_entry  = $wp_filter[ $hook ];
		$callbacks_map = is_object( $filter_entry ) && property_exists( $filter_entry, 'callbacks' )
			? $filter_entry->callbacks
			: (array) $filter_entry;

		$labels = array();
		foreach ( $callbacks_map as $priority_callbacks ) {
			if ( ! is_array( $priority_callbacks ) ) {
				continue;
			}
			foreach ( $priority_callbacks as $cb ) {
				if ( ! isset( $cb['function'] ) ) {
					continue;
				}
				$label = self::callable_label( $cb['function'] );
				if ( null !== $label && ! in_array( $label, $labels, true ) ) {
					$labels[] = $label;
				}
			}
		}

		return $labels;
	}

	/**
	 * Returns a human-readable string representation of a callable.
	 *
	 * @param mixed $cb Any callable.
	 * @return string|null
	 */
	public static function callable_label( $cb ): ?string {
		if ( is_string( $cb ) ) {
			return $cb . '()';
		}
		if ( $cb instanceof \Closure ) {
			return '{closure}';
		}
		if ( is_array( $cb ) && 2 === count( $cb ) ) {
			$class  = is_object( $cb[0] ) ? get_class( $cb[0] ) : (string) $cb[0];
			$method = (string) $cb[1];
			return $class . '::' . $method . '()';
		}
		return null;
	}

	/**
	 * Returns an overdue urgency slug for a cron timestamp.
	 *
	 * - 'warning'  : overdue less than 1 hour
	 * - 'error'    : overdue 1 h – 24 h
	 * - 'critical' : overdue more than 1 day
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	public static function overdue_urgency( int $timestamp ): string {
		$diff = time() - $timestamp;
		if ( $diff < 3600 ) {
			return 'warning';
		}
		if ( $diff < 86400 ) {
			return 'error';
		}
		return 'critical';
	}

	// -------------------------------------------------------------------------
	// AJAX hooks registration
	// -------------------------------------------------------------------------

	/**
	 * Registers AJAX action hooks for the cron viewer.
	 */
	public static function register_ajax_hooks(): void {
		add_action( 'wp_ajax_gdc_cron_sources', array( self::class, 'ajax_cron_sources' ) );
		add_action( 'wp_ajax_gdc_cron_sources_stream', array( self::class, 'ajax_cron_sources_stream' ) );
		add_action( 'wp_ajax_gdc_cron_run', array( self::class, 'ajax_cron_run' ) );
		add_action( 'wp_ajax_gdc_cron_delete', array( self::class, 'ajax_cron_delete' ) );
		add_action( 'wp_ajax_gdc_cron_bulk_delete', array( self::class, 'ajax_cron_bulk_delete' ) );
	}

	// -------------------------------------------------------------------------
	// AJAX: run / delete
	// -------------------------------------------------------------------------

	/**
	 * AJAX handler: deletes multiple scheduled cron events in one request.
	 *
	 * Required POST params: events (array of JSON strings, each with
	 * hook, timestamp, and optional args), _ajax_nonce.
	 */
	public static function ajax_cron_bulk_delete(): void {
		check_ajax_referer( self::NONCE_BULK );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}

		$raw = isset( $_POST['events'] ) && is_array( $_POST['events'] )
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			? wp_unslash( $_POST['events'] )
			: array();

		$deleted = 0;
		$failed  = 0;

		foreach ( $raw as $item ) {
			$event = json_decode( (string) $item, true );

			if ( ! is_array( $event ) || empty( $event['hook'] ) ) {
				++$failed;
				continue;
			}

			$hook = preg_replace( '/[^a-zA-Z0-9_\-\/\.]/', '', substr( (string) $event['hook'], 0, 200 ) );
			$args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();

			if ( '' === $hook ) {
				++$failed;
				continue;
			}

			// Re-check ownership server-side; the client only sends rows it
			// believed to be orphaned, but that state can be stale.
			if ( ! self::is_orphan_hook( $hook ) ) {
				++$failed;
				continue;
			}

			$result = wp_unschedule_event(
				isset( $event['timestamp'] ) ? (int) $event['timestamp'] : 0,
				$hook,
				$args
			);

			if ( false === $result ) {
				++$failed;
			} else {
				++$deleted;
			}
		}

		wp_send_json_success(
			array(
				'deleted' => $deleted,
				'failed'  => $failed,
			)
		);
	}

	/**
	 * AJAX handler: triggers a scheduled cron hook immediately.
	 *
	 * Mirrors wp-cron by setting DOING_CRON and passing the stored arguments.
	 * One-off events are unscheduled afterwards so they do not run twice.
	 *
	 * Required POST params: hook (string), _ajax_nonce. Optional: timestamp, args.
	 */
	public static function ajax_cron_run(): void {
		check_ajax_referer( self::NONCE_RUN );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}

		$hook = isset( $_POST['hook'] )
			? preg_replace( '/[^a-zA-Z0-9_\-\/\.]/', '', substr( (string) wp_unslash( $_POST['hook'] ), 0, 200 ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: '';

		if ( '' === $hook ) {
			wp_send_json_error( 'Invalid hook', 400 );
		}

		if ( ! self::hook_is_scheduled( $hook ) ) {
			wp_send_json_error( 'This hook is not scheduled.', 404 );
		}

		$timestamp = isset( $_POST['timestamp'] ) ? (int) $_POST['timestamp'] : 0;
		$raw_args  = isset( $_POST['args'] )
			? json_decode( wp_unslash( (string) $_POST['args'] ), true ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: array();
		$args      = is_array( $raw_args ) ? $raw_args : array();

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() && ! defined( 'DOING_CRON' ) ) {
			define( 'DOING_CRON', true );
		}

		GDC_Cron_Log::begin_run( $hook, 'manual' );
		do_action_ref_array( $hook, $args ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores
		GDC_Cron_Log::end_run( $hook );

		if ( self::is_one_off_event( $hook, $timestamp, $args ) ) {
			wp_unschedule_event( $timestamp, $hook, $args );
		}

		wp_send_json_success(
			array(
				'hook'      => $hook,
				'timestamp' => $timestamp,
			)
		);
	}

	/**
	 * Returns true when the given event exists and has no recurrence.
	 *
	 * @param string $hook      Hook name.
	 * @param int    $timestamp Scheduled timestamp.
	 * @param array  $args      Event arguments.
	 * @return bool
	 */
	private static function is_one_off_event( string $hook, int $timestamp, array $args ): bool {
		$crons = _get_cron_array();

		if ( ! is_array( $crons ) || empty( $crons[ $timestamp ][ $hook ] ) ) {
			return false;
		}

		foreach ( $crons[ $timestamp ][ $hook ] as $event ) {
			$event_args = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();

			if ( wp_json_encode( $event_args ) !== wp_json_encode( $args ) ) {
				continue;
			}

			return empty( $event['schedule'] );
		}

		return false;
	}

	/**
	 * AJAX handler: deletes a single scheduled cron event.
	 *
	 * Required POST params: hook (string), timestamp (int), args (JSON string), _ajax_nonce.
	 */
	public static function ajax_cron_delete(): void {
		check_ajax_referer( self::NONCE_DELETE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}

		$hook = isset( $_POST['hook'] )
			? preg_replace( '/[^a-zA-Z0-9_\-\/\.]/', '', substr( (string) wp_unslash( $_POST['hook'] ), 0, 200 ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: '';

		if ( '' === $hook ) {
			wp_send_json_error( 'Invalid hook', 400 );
		}

		$raw_args = isset( $_POST['args'] )
			? json_decode( wp_unslash( (string) $_POST['args'] ), true ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			: array();

		$args = is_array( $raw_args ) ? $raw_args : array();

		$result = wp_unschedule_event(
			isset( $_POST['timestamp'] ) ? (int) $_POST['timestamp'] : 0,
			$hook,
			$args
		);

		if ( false === $result ) {
			wp_send_json_error( 'Could not delete event', 500 );
		}

		wp_send_json_success( array( 'hook' => $hook ) );
	}

	// -------------------------------------------------------------------------
	// AJAX: sources (batch + stream)
	// -------------------------------------------------------------------------

	/**
	 * AJAX handler: resolves source info for a list of cron hook names.
	 *
	 * Accepts POST param `hooks[]` - an array of hook name strings.
	 * Returns a JSON object keyed by hook name, value is the source descriptor.
	 */
	public static function ajax_cron_sources(): void {
		check_ajax_referer( self::NONCE_SOURCES );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}

		$raw = isset( $_POST['hooks'] ) && is_array( $_POST['hooks'] )
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			? wp_unslash( $_POST['hooks'] )
			: array();

		$result = array();
		foreach ( $raw as $hook ) {
			$hook = preg_replace( '/[^a-zA-Z0-9_\-\/\.]/', '', substr( (string) $hook, 0, 200 ) );
			if ( '' !== $hook ) {
				$result[ $hook ] = self::escape_source_for_html( self::resolve_hook_source( $hook ) );
			}
		}

		wp_send_json_success( $result );
	}

	/**
	 * AJAX handler: streams source info for cron hook names as NDJSON.
	 *
	 * Each resolved hook is written to output immediately so the browser can
	 * update individual cells as results arrive, without waiting for the full batch.
	 */
	public static function ajax_cron_sources_stream(): void {
		check_ajax_referer( self::NONCE_SOURCES );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			status_header( 403 );
			wp_die( 'Forbidden' );
		}

		$raw = isset( $_POST['hooks'] ) && is_array( $_POST['hooks'] )
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			? wp_unslash( $_POST['hooks'] )
			: array();

		// End any output buffering so each line reaches the client immediately.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		header( 'Content-Type: application/x-ndjson; charset=utf-8' );
		header( 'X-Accel-Buffering: no' ); // Prevent nginx from buffering.
		header( 'Cache-Control: no-store, no-cache, must-revalidate' );

		self::output_cron_sources_stream( $raw );

		wp_die();
	}

	/**
	 * Outputs resolved hook sources as NDJSON lines, flushing after each.
	 *
	 * Extracted as a public method so the streaming logic can be tested
	 * independently of the HTTP-header and output-buffer handling.
	 *
	 * @param array<mixed> $raw_hooks Unsanitised hook name values from the request.
	 */
	public static function output_cron_sources_stream( array $raw_hooks ): void {
		foreach ( $raw_hooks as $hook ) {
			$hook = preg_replace( '/[^a-zA-Z0-9_\-\/\.]/', '', substr( (string) $hook, 0, 200 ) );
			if ( '' === $hook ) {
				continue;
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Names are HTML-escaped by escape_source_for_html() before JSON encoding.
			echo wp_json_encode(
				array(
					'hook'   => $hook,
					'source' => self::escape_source_for_html( self::resolve_hook_source( $hook ) ),
				)
			) . "\n";
			flush();
		}
	}

	/**
	 * HTML-escapes the human-readable fields of a source descriptor.
	 *
	 * The descriptors are rendered into the admin table via innerHTML on the
	 * client, so names derived from plugin/theme directory names must be
	 * escaped before they leave the server.
	 *
	 * @param array{type: string, name: string, slug: string} $source Source descriptor.
	 * @return array{type: string, name: string, slug: string} Escaped copy.
	 */
	public static function escape_source_for_html( array $source ): array {
		$source['name'] = htmlspecialchars( (string) $source['name'], ENT_QUOTES, 'UTF-8' );
		$source['slug'] = htmlspecialchars( (string) $source['slug'], ENT_QUOTES, 'UTF-8' );
		return $source;
	}

	/**
	 * Resolves the origin (WordPress core, a plugin, or a theme) of a cron hook.
	 *
	 * Inspects registered callbacks via $wp_filter to determine the source file,
	 * then maps it to the appropriate source category.
	 *
	 * @param string $hook Hook name to inspect.
	 * @return array{type: string, name: string, slug: string}
	 */
	public static function resolve_hook_source( string $hook ): array {
		global $wp_filter;

		if ( empty( $wp_filter[ $hook ] ) ) {
			return self::find_hook_in_files( $hook );
		}

		$filter_entry  = $wp_filter[ $hook ];
		$callbacks_map = is_object( $filter_entry ) && property_exists( $filter_entry, 'callbacks' )
			? $filter_entry->callbacks
			: (array) $filter_entry;

		$sources = array();

		foreach ( $callbacks_map as $priority_callbacks ) {
			if ( ! is_array( $priority_callbacks ) ) {
				continue;
			}
			foreach ( $priority_callbacks as $cb ) {
				if ( ! isset( $cb['function'] ) ) {
					continue;
				}
				$file = self::get_callback_file( $cb['function'] );
				if ( null === $file ) {
					continue;
				}
				$source = self::classify_file_source( $file );
				$key    = $source['type'] . ':' . $source['slug'];
				if ( ! isset( $sources[ $key ] ) ) {
					$sources[ $key ] = $source;
				}
			}
		}

		if ( empty( $sources ) ) {
			return self::find_hook_in_files( $hook );
		}

		uasort(
			$sources,
			static function ( array $a, array $b ): int {
				$order = array(
					'plugin'  => 0,
					'theme'   => 1,
					'core'    => 2,
					'unknown' => 3,
				);
				return ( $order[ $a['type'] ] ?? 3 ) - ( $order[ $b['type'] ] ?? 3 );
			}
		);

		return reset( $sources );
	}

	/**
	 * Returns the resolved file path for a callable, or null when not determinable.
	 *
	 * @param mixed $hook_cb Any callable (string function name, [object|string, method] array, Closure).
	 * @return string|null Forward-slash normalised absolute path, or null.
	 */
	private static function get_callback_file( $hook_cb ): ?string {
		try {
			if ( $hook_cb instanceof \Closure || ( is_string( $hook_cb ) && function_exists( $hook_cb ) ) ) {
				$ref  = new \ReflectionFunction( $hook_cb );
				$file = $ref->getFileName();
			} elseif ( is_array( $hook_cb ) && 2 === count( $hook_cb ) ) {
				$ref  = new \ReflectionMethod( $hook_cb[0], $hook_cb[1] );
				$file = $ref->getFileName();
			} else {
				return null;
			}
			return false !== $file ? str_replace( '\\', '/', $file ) : null;
		} catch ( \ReflectionException $e ) {
			return null;
		}
	}

	/**
	 * Maps an absolute file path to a source descriptor (core, plugin, theme, or unknown).
	 *
	 * Checks plugin directories before ABSPATH to handle installations where
	 * wp-content resides inside the WordPress root.
	 *
	 * @param string $file Forward-slash normalised absolute file path.
	 * @return array{type: string, name: string, slug: string}
	 */
	private static function classify_file_source( string $file ): array {
		$content_dir = rtrim( str_replace( '\\', '/', WP_CONTENT_DIR ), '/' );
		$plugins_dir = defined( 'WP_PLUGIN_DIR' )
			? rtrim( str_replace( '\\', '/', WP_PLUGIN_DIR ), '/' )
			: $content_dir . '/plugins';
		$mu_dir      = defined( 'WPMU_PLUGIN_DIR' )
			? rtrim( str_replace( '\\', '/', WPMU_PLUGIN_DIR ), '/' )
			: $content_dir . '/mu-plugins';
		$themes_dir  = $content_dir . '/themes';
		$abspath     = rtrim( str_replace( '\\', '/', ABSPATH ), '/' );

		if ( 0 === strpos( $file, $plugins_dir . '/' ) ) {
			$slug = explode( '/', substr( $file, strlen( $plugins_dir ) + 1 ) )[0];
			return array(
				'type' => 'plugin',
				'name' => $slug,
				'slug' => $slug,
			);
		}

		if ( 0 === strpos( $file, $mu_dir . '/' ) ) {
			$slug = explode( '/', substr( $file, strlen( $mu_dir ) + 1 ) )[0];
			return array(
				'type' => 'plugin',
				'name' => $slug . ' (mu)',
				'slug' => $slug,
			);
		}

		if ( 0 === strpos( $file, $themes_dir . '/' ) ) {
			$slug = explode( '/', substr( $file, strlen( $themes_dir ) + 1 ) )[0];
			return array(
				'type' => 'theme',
				'name' => $slug,
				'slug' => $slug,
			);
		}

		if ( 0 === strpos( $file, $abspath . '/' ) || $file === $abspath ) {
			return array(
				'type' => 'core',
				'name' => 'WordPress',
				'slug' => 'core',
			);
		}

		return array(
			'type' => 'unknown',
			'name' => '-',
			'slug' => '',
		);
	}

	/**
	 * Per-request cache of resolved hook sources.
	 *
	 * @var array<string, array{type: string, name: string, slug: string}>
	 */
	private static array $hook_source_cache = array();

	/**
	 * Clears the per-request hook source cache (used by tests).
	 */
	public static function reset_hook_source_cache(): void {
		self::$hook_source_cache = array();
	}

	/**
	 * Returns the transient cache key for a hook source lookup.
	 *
	 * @param string $hook Hook name.
	 * @return string
	 */
	private static function hook_source_cache_key( string $hook ): string {
		return 'gdc_cron_src_' . md5( $hook );
	}

	/**
	 * Returns true when the hook name appears in plugin, theme or core files.
	 *
	 * Used by the orphan badge so a hook whose callbacks are only registered
	 * on the front end is not reported as orphaned.
	 *
	 * @param string $hook Hook name.
	 * @return bool
	 */
	public static function hook_exists_in_files( string $hook ): bool {
		$source = self::find_hook_in_files( $hook );

		return isset( $source['type'] ) && 'unknown' !== $source['type'];
	}

	/**
	 * Fallback source detection when no callbacks are registered in $wp_filter.
	 *
	 * Scans PHP files in plugin, theme, and WordPress core directories for the
	 * hook name string. Results are cached per request via a static variable and
	 * in a transient (24 h for matches, 1 h for misses) to avoid repeated
	 * full-tree disk scans for the same hook.
	 *
	 * @param string $hook Hook name to search for in file contents.
	 * @return array{type: string, name: string, slug: string}
	 */
	private static function find_hook_in_files( string $hook ): array {
		if ( array_key_exists( $hook, self::$hook_source_cache ) ) {
			return self::$hook_source_cache[ $hook ];
		}

		$transient_key = self::hook_source_cache_key( $hook );
		$cached        = get_transient( $transient_key );

		if ( is_array( $cached ) && isset( $cached['type'] ) ) {
			self::$hook_source_cache[ $hook ] = $cached;
			return $cached;
		}

		$content_dir = rtrim( str_replace( '\\', '/', WP_CONTENT_DIR ), '/' );
		$plugins_dir = defined( 'WP_PLUGIN_DIR' )
			? rtrim( str_replace( '\\', '/', WP_PLUGIN_DIR ), '/' )
			: $content_dir . '/plugins';
		$mu_dir      = defined( 'WPMU_PLUGIN_DIR' )
			? rtrim( str_replace( '\\', '/', WPMU_PLUGIN_DIR ), '/' )
			: $content_dir . '/mu-plugins';
		$themes_dir  = $content_dir . '/themes';
		$abspath     = rtrim( str_replace( '\\', '/', ABSPATH ), '/' );

		$found = self::scan_slug_dirs( $hook, $plugins_dir, 'plugin' )
			?? self::scan_root_php_files( $hook, $plugins_dir, 'plugin' )
			?? self::scan_slug_dirs( $hook, $mu_dir, 'plugin', true )
			?? self::scan_root_php_files( $hook, $mu_dir, 'plugin' )
			?? self::scan_slug_dirs( $hook, $themes_dir, 'theme' );

		if ( null === $found ) {
			foreach ( array( $abspath . '/wp-includes', $abspath . '/wp-admin' ) as $core_dir ) {
				if ( self::hook_string_in_tree( $hook, $core_dir ) ) {
					$found = array(
						'type' => 'core',
						'name' => 'WordPress',
						'slug' => 'core',
					);
					break;
				}
			}
		}

		$result                           = $found ?? array(
			'type' => 'unknown',
			'name' => '-',
			'slug' => '',
		);
		self::$hook_source_cache[ $hook ] = $result;

		// Negative results expire quickly: a plugin activated later may register
		// the hook, and a stale "unknown" would make a live event look orphaned.
		$ttl = 'unknown' === $result['type'] ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
		set_transient( $transient_key, $result, $ttl );

		return $result;
	}

	/**
	 * Clears resolved hook sources after the plugin/theme set changes.
	 *
	 * Hook names can start or stop existing when plugins are activated,
	 * deactivated or updated, so the negative cache must not outlive that.
	 */
	public static function flush_hook_source_cache(): void {
		self::$hook_source_cache = array();

		global $wpdb;

		if ( empty( $wpdb->options ) ) {
			return;
		}

		$prefix       = $wpdb->esc_like( '_transient_gdc_cron_src_' ) . '%';
		$timeout_like = $wpdb->esc_like( '_transient_timeout_gdc_cron_src_' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Bulk cache invalidation after a plugin lifecycle change.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$prefix,
				$timeout_like
			)
		);
	}

	/**
	 * Iterates the immediate subdirectories of $base_dir (plugin or theme slugs),
	 * returning a source descriptor for the first slug directory whose PHP file
	 * tree contains the hook name as a literal string.
	 *
	 * @param string $hook     Hook name to search for.
	 * @param string $base_dir Absolute path to the plugins or themes base directory.
	 * @param string $type     'plugin' or 'theme'.
	 * @param bool   $mu       Whether the directory is the must-use-plugins directory.
	 * @return array{type: string, name: string, slug: string}|null
	 */
	private static function scan_slug_dirs( string $hook, string $base_dir, string $type, bool $mu = false ): ?array {
		if ( ! is_dir( $base_dir ) ) {
			return null;
		}

		$slug_dirs = glob( rtrim( $base_dir, '/' ) . '/*', GLOB_ONLYDIR );
		if ( ! $slug_dirs ) {
			return null;
		}

		foreach ( $slug_dirs as $slug_dir ) {
			if ( self::hook_string_in_tree( $hook, $slug_dir ) ) {
				$slug = basename( $slug_dir );
				return array(
					'type' => $type,
					'name' => $mu ? $slug . ' (mu)' : $slug,
					'slug' => $slug,
				);
			}
		}

		return null;
	}

	/**
	 * Scans single PHP files at the immediate root of $base_dir (e.g. plugins/*.php)
	 * for the hook name literal, returning a source descriptor on first match.
	 *
	 * Handles plugins distributed as a single file rather than inside a sub-directory.
	 *
	 * @param string $hook     Hook name to search for.
	 * @param string $base_dir Absolute path to the base directory.
	 * @param string $type     'plugin' or 'theme'.
	 * @return array{type: string, name: string, slug: string}|null
	 */
	private static function scan_root_php_files( string $hook, string $base_dir, string $type ): ?array {
		if ( ! is_dir( $base_dir ) ) {
			return null;
		}

		$php_files = glob( rtrim( $base_dir, '/' ) . '/*.php' );
		if ( ! is_array( $php_files ) ) {
			$php_files = array();
		}
		foreach ( $php_files as $file ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$contents = file_get_contents( $file );
			if ( false !== $contents && false !== strpos( $contents, $hook ) ) {
				$slug = basename( $file, '.php' );
				return array(
					'type' => $type,
					'name' => $slug,
					'slug' => $slug,
				);
			}
		}

		return null;
	}

	/**
	 * Returns true when at least one PHP file in the given directory tree
	 * contains the hook name as a literal substring.
	 *
	 * @param string $hook Hook name string to search for.
	 * @param string $dir  Absolute path to the directory to scan.
	 * @return bool
	 */
	private static function hook_string_in_tree( string $hook, string $dir ): bool {
		if ( ! is_dir( $dir ) ) {
			return false;
		}

		$it = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \RecursiveDirectoryIterator::SKIP_DOTS )
		);
		foreach ( $it as $php_file ) {
			if ( ! $php_file->isFile() || 'php' !== $php_file->getExtension() ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$contents = file_get_contents( $php_file->getPathname() );
			if ( false !== $contents && false !== strpos( $contents, $hook ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns a human-readable relative time string for a cron timestamp.
	 *
	 * @param int $timestamp Unix timestamp of the scheduled event.
	 * @return string E.g. "in 5 minutes" or "3 hours ago".
	 */
	public static function human_time_diff( int $timestamp ): string {
		$now  = time();
		$diff = $timestamp - $now;

		if ( $diff < 0 ) {
			return human_time_diff( $timestamp, $now ) . ' ' . __( 'ago', 'globus-debug-control' );
		}

		return __( 'in', 'globus-debug-control' ) . ' ' . human_time_diff( $now, $timestamp );
	}

	/**
	 * Returns a compact human-readable label for a cron interval in seconds.
	 *
	 * @param int $seconds Interval in seconds.
	 * @return string E.g. "15m", "1h", "1d".
	 */
	public static function interval_label( int $seconds ): string {
		if ( $seconds < 60 ) {
			return $seconds . 's';
		}

		if ( $seconds < 3600 ) {
			return round( $seconds / 60 ) . 'm';
		}

		if ( $seconds < 86400 ) {
			return round( $seconds / 3600 ) . 'h';
		}

		return round( $seconds / 86400 ) . 'd';
	}
}


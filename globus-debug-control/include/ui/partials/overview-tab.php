<?php
/**
 * Overview module: health, KPIs, charts and environment.
 *
 * Expects:
 * - $gdc         Output of GDC_Overview::get_data().
 * - $gdc_version Plugin version.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- All dynamic output comes from GDC_UI helpers, which escape internally.

$gdc_options = $gdc['options'];
$gdc_enabled = ! empty( $gdc_options['enabled'] );
$gdc_health  = $gdc['health'];
$gdc_log     = $gdc['log'];
$gdc_last    = is_array( $gdc['last_fatal'] ) && ! empty( $gdc['last_fatal']['message'] ) ? $gdc['last_fatal'] : null;
$gdc_wp_ver  = isset( $GLOBALS['wp_version'] ) ? (string) $GLOBALS['wp_version'] : '';
$gdc_charts  = $gdc['charts'];

$gdc_onboarding = isset( $gdc['onboarding'] ) && is_array( $gdc['onboarding'] )
	? $gdc['onboarding']
	: array(
		'visible'      => false,
		'capture_done' => false,
		'test_done'    => false,
		'log_viewed'   => false,
	);

$gdc_wp_debug     = ! empty( $gdc['wp_config']['wp_debug'] );
$gdc_debug_log    = ! empty( $gdc['wp_config']['wp_debug_log'] );
$gdc_capture      = $gdc_wp_debug && ( ! empty( $gdc_options['log_enabled'] ) || $gdc_debug_log );
$gdc_hero_state   = ! $gdc_enabled ? 'off' : ( $gdc_capture ? 'active' : 'partial' );
$gdc_onboard_done = (int) ! empty( $gdc_onboarding['capture_done'] )
	+ (int) ! empty( $gdc_onboarding['test_done'] )
	+ (int) ! empty( $gdc_onboarding['log_viewed'] );

$gdc_off_title     = __( 'WordPress is handling PHP errors', 'globus-debug-control' );
$gdc_off_sub       = __( 'WordPress defaults apply: no filtering, no plugin log, no display override. wp-config.php is unchanged.', 'globus-debug-control' );
$gdc_partial_title = __( 'GLOBUS is on, but errors are not captured', 'globus-debug-control' );
$gdc_partial_sub   = $gdc_wp_debug
	? __( 'Logging is off, so errors are not written to the log yet. Turn logging on to start collecting them.', 'globus-debug-control' )
	: __( 'WP_DEBUG is off, so PHP does not report errors yet. Enable logging to start collecting them.', 'globus-debug-control' );
$gdc_active_title  = __( 'GLOBUS is handling PHP errors', 'globus-debug-control' );
$gdc_active_sub    = sprintf(
	/* translators: %d: number of suppressed error types */
	_n( 'Filtering, logging and display are active. %d error type suppressed.', 'Filtering, logging and display are active. %d error types suppressed.', (int) $gdc['suppressed'], 'globus-debug-control' ),
	(int) $gdc['suppressed']
);

if ( 'active' === $gdc_hero_state ) {
	$gdc_hero_title = $gdc_active_title;
	$gdc_hero_sub   = $gdc_active_sub;
} elseif ( 'partial' === $gdc_hero_state ) {
	$gdc_hero_title = $gdc_partial_title;
	$gdc_hero_sub   = $gdc_partial_sub;
} else {
	$gdc_hero_title = $gdc_off_title;
	$gdc_hero_sub   = $gdc_off_sub;
}

$gdc_hero_icon = 'active' === $gdc_hero_state ? 'shieldCheck' : 'shield';
?>
<div class="gdc-page" data-page="overview">
	<div class="gdc-pagehead">
		<div>
			<h1 class="gdc-pagehead-title"><?php esc_html_e( 'Overview', 'globus-debug-control' ); ?></h1>
			<div class="gdc-pagehead-sub"><?php esc_html_e( 'Debug readiness, error log and diagnostics in one place.', 'globus-debug-control' ); ?></div>
		</div>
		<div class="gdc-pagehead-actions">
			<a class="gdc-btn gdc-btn--surface" href="<?php echo esc_url( GDC_UI::module_url( 'settings' ) ); ?>">
				<?php echo GDC_UI::icon( 'gear' ); ?>
				<?php esc_html_e( 'Settings', 'globus-debug-control' ); ?>
			</a>
			<a class="gdc-btn gdc-btn--pri" href="<?php echo esc_url( GDC_UI::module_url( 'log' ) ); ?>">
				<?php echo GDC_UI::icon( 'code' ); ?>
				<?php esc_html_e( 'Open error log', 'globus-debug-control' ); ?>
			</a>
		</div>
	</div>

	<div class="gdc-settings-layout">
		<?php
		$gdc_nav          = GDC_UI::nav( 'overview' );
		$gdc_active_label = __( 'Overview', 'globus-debug-control' );
		require GDC_INCLUDES . '/ui/partials/snav.php';
		?>

		<div class="gdc-settings-content">

			<div class="gdc-card gdc-hero gdc-mb-3h" data-gdc-capture="<?php echo $gdc_capture ? '1' : '0'; ?>">
				<div class="gdc-hero-main">
					<span class="<?php echo 'active' === $gdc_hero_state ? 'gdc-tx-green' : 'gdc-tx-amber'; ?>" data-gdc-state-icon>
						<?php echo GDC_UI::icon( $gdc_hero_icon, 'gdc-ico--lg' ); ?>
					</span>
					<div class="gdc-fill">
						<div
							class="gdc-hero-title"
							data-gdc-state-title
							data-off-title="<?php echo esc_attr( $gdc_off_title ); ?>"
							data-partial-title="<?php echo esc_attr( $gdc_partial_title ); ?>"
							data-active-title="<?php echo esc_attr( $gdc_active_title ); ?>"
						>
							<?php echo esc_html( $gdc_hero_title ); ?>
						</div>
						<div
							class="gdc-hero-sub"
							data-gdc-state-sub
							data-off-sub="<?php echo esc_attr( $gdc_off_sub ); ?>"
							data-partial-sub="<?php echo esc_attr( $gdc_partial_sub ); ?>"
							data-active-sub="<?php echo esc_attr( $gdc_active_sub ); ?>"
						>
							<?php echo esc_html( $gdc_hero_sub ); ?>
						</div>
					</div>
					<div class="gdc-hero-toggle">
						<div class="gdc-col">
							<span class="gdc-fs-sm gdc-fw-semibold"><?php esc_html_e( 'GLOBUS handling', 'globus-debug-control' ); ?></span>
							<span class="gdc-fs-2xs gdc-dim"><?php esc_html_e( 'Filtering, logging, display', 'globus-debug-control' ); ?></span>
						</div>
						<?php echo GDC_UI::help( __( 'When off, WordPress defaults apply: no error filtering, no plugin log and no display_errors override. The plugin stays active in WordPress; wp-config.php is never edited.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
						<button
							type="button"
							class="gdc-toggle <?php echo $gdc_enabled ? 'is-on' : ''; ?>"
							role="switch"
							aria-checked="<?php echo $gdc_enabled ? 'true' : 'false'; ?>"
							aria-label="<?php esc_attr_e( 'Enable GLOBUS Debug Control', 'globus-debug-control' ); ?>"
							data-gdc-ajax-toggle
							data-key="enabled"
							data-value="<?php echo $gdc_enabled ? '1' : '0'; ?>"
						>
							<span class="gdc-toggle-knob"></span>
						</button>
					</div>
				</div>
				<div class="gdc-hero-actions">
					<a class="gdc-btn" href="<?php echo esc_url( GDC_UI::module_url( 'wpcfg' ) ); ?>">
						<?php echo GDC_UI::icon( 'debug' ); ?>
						<?php esc_html_e( 'WP_DEBUG', 'globus-debug-control' ); ?>
					</a>
					<a class="gdc-btn" href="#gdc-systeminfo">
						<?php echo GDC_UI::icon( 'system' ); ?>
						<?php esc_html_e( 'System info', 'globus-debug-control' ); ?>
					</a>
				</div>
			</div>

			<?php if ( ! empty( $gdc_onboarding['visible'] ) ) : ?>
				<div class="gdc-card gdc-card-pad gdc-mb-3h gdc-onboarding" id="gdc-onboarding">
					<div class="gdc-section-head">
						<div class="gdc-fill">
							<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'Set up error capture in three steps', 'globus-debug-control' ); ?></h2>
							<div class="gdc-fs-xs gdc-dim gdc-mt-xs"><?php esc_html_e( 'Each step is one click. The test error proves the log works before a real error happens.', 'globus-debug-control' ); ?></div>
						</div>
						<?php echo GDC_UI::chip( sprintf( '%d / 3', $gdc_onboard_done ), 3 === $gdc_onboard_done ? 'green' : 'blue' ); ?>
					</div>

					<ol class="gdc-onboarding-steps">
						<li class="gdc-onboarding-step<?php echo ! empty( $gdc_onboarding['capture_done'] ) ? ' is-done' : ''; ?>">
							<span class="gdc-onboarding-num">1</span>
							<div class="gdc-fill">
								<div class="gdc-fw-semibold"><?php esc_html_e( 'Capture PHP errors', 'globus-debug-control' ); ?></div>
								<div class="gdc-fs-xs gdc-dim"><?php esc_html_e( 'WP_DEBUG and error logging are on.', 'globus-debug-control' ); ?></div>
							</div>
							<div class="gdc-onboarding-action">
								<?php if ( ! empty( $gdc_onboarding['capture_done'] ) ) : ?>
									<?php echo GDC_UI::chip( __( 'Done', 'globus-debug-control' ), 'green' ); ?>
								<?php else : ?>
									<?php GDC_WpConfig_Debug::render_quick_enable_form( 'overview' ); ?>
								<?php endif; ?>
							</div>
						</li>

						<li class="gdc-onboarding-step<?php echo ! empty( $gdc_onboarding['test_done'] ) ? ' is-done' : ''; ?>">
							<span class="gdc-onboarding-num">2</span>
							<div class="gdc-fill">
								<div class="gdc-fw-semibold"><?php esc_html_e( 'Send a test error', 'globus-debug-control' ); ?></div>
								<div class="gdc-fs-xs gdc-dim"><?php esc_html_e( 'One click writes a line to the log.', 'globus-debug-control' ); ?></div>
							</div>
							<div class="gdc-onboarding-action">
								<?php if ( ! empty( $gdc_onboarding['test_done'] ) ) : ?>
									<?php echo GDC_UI::chip( __( 'Done', 'globus-debug-control' ), 'green' ); ?>
								<?php else : ?>
									<button
										type="button"
										class="gdc-btn gdc-btn--surface gdc-btn--sm gdc-generate-error"
										data-type="fatal"
										<?php disabled( empty( $gdc_onboarding['capture_done'] ) ); ?>
									>
										<?php echo GDC_UI::icon( 'code', 'gdc-ico--xs' ); ?>
										<?php esc_html_e( 'Send test error', 'globus-debug-control' ); ?>
									</button>
								<?php endif; ?>
							</div>
						</li>

						<li class="gdc-onboarding-step<?php echo ! empty( $gdc_onboarding['log_viewed'] ) ? ' is-done' : ''; ?>">
							<span class="gdc-onboarding-num">3</span>
							<div class="gdc-fill">
								<div class="gdc-fw-semibold"><?php esc_html_e( 'Open the error log', 'globus-debug-control' ); ?></div>
								<div class="gdc-fs-xs gdc-dim"><?php esc_html_e( 'See the test line and every later error.', 'globus-debug-control' ); ?></div>
							</div>
							<div class="gdc-onboarding-action">
								<?php if ( ! empty( $gdc_onboarding['log_viewed'] ) ) : ?>
									<?php echo GDC_UI::chip( __( 'Done', 'globus-debug-control' ), 'green' ); ?>
								<?php else : ?>
									<a class="gdc-btn gdc-btn--surface gdc-btn--sm" href="<?php echo esc_url( GDC_UI::module_url( 'log' ) ); ?>">
										<?php echo GDC_UI::icon( 'code', 'gdc-ico--xs' ); ?>
										<?php esc_html_e( 'Open log', 'globus-debug-control' ); ?>
									</a>
								<?php endif; ?>
							</div>
						</li>
					</ol>

					<?php if ( ! empty( $gdc_onboarding['test_done'] ) ) : ?>
						<div class="gdc-alert gdc-alert--success gdc-mt-3">
							<p class="gdc-fw-semibold"><?php esc_html_e( 'It works.', 'globus-debug-control' ); ?></p>
							<p class="gdc-fs-xs"><?php esc_html_e( 'The plugin captured a test error and wrote it to the log.', 'globus-debug-control' ); ?></p>
						</div>
					<?php endif; ?>

					<form method="post" class="gdc-onboarding-dismiss">
						<?php wp_nonce_field( GDC_Overview::ONBOARDING_NONCE ); ?>
						<input type="hidden" name="gdc_onboarding_dismiss" value="1">
						<button type="submit" class="gdc-btn gdc-btn--ghost gdc-btn--sm"><?php esc_html_e( 'Hide this guide', 'globus-debug-control' ); ?></button>
					</form>
				</div>
			<?php else : ?>
				<div class="gdc-dependency gdc-mb-3h"><?php GDC_WpConfig_Debug::render_dependency_notice( 'overview' ); ?></div>
			<?php endif; ?>

			<div class="gdc-mb-3h">
				<div class="gdc-quick-grid">
					<?php
					echo GDC_UI::action_card( GDC_UI::module_url( 'log' ), 'code', __( 'Open error log', 'globus-debug-control' ), __( 'Read, filter and export debug.log.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
					echo GDC_UI::action_card( GDC_UI::module_url( 'wpcfg' ), 'debug', __( 'Toggle wp-config', 'globus-debug-control' ), __( 'Change WP_DEBUG constants safely.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
					echo GDC_UI::action_card( GDC_UI::module_url( 'cron' ), 'clock', __( 'Review cron tasks', 'globus-debug-control' ), __( 'Find overdue and orphaned hooks.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
					echo GDC_UI::action_card( GDC_UI::module_url( 'transients' ), 'transient', __( 'Purge transients', 'globus-debug-control' ), __( 'Clear expired rows in one click.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
					echo GDC_UI::action_card( GDC_UI::module_url( 'http' ), 'globe', __( 'Inspect HTTP requests', 'globus-debug-control' ), __( 'See outgoing API calls and errors.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
					echo GDC_UI::action_card( GDC_UI::module_url( 'constants' ), 'list', __( 'Browse constants', 'globus-debug-control' ), __( 'Read runtime constants with secrets masked.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
					?>
				</div>
			</div>

			<div class="gdc-grid gdc-grid--4 gdc-mb-3h">
				<a class="gdc-card gdc-kpi" href="<?php echo esc_url( GDC_UI::module_url( 'log' ) ); ?>">
					<div class="gdc-kpi-label"><?php esc_html_e( 'Log size', 'globus-debug-control' ); ?></div>
					<div class="gdc-kpi-n"><span class="gdc-stat"><?php echo esc_html( $gdc_log['exists'] ? size_format( (int) $gdc_log['size'] ) : '—' ); ?></span></div>
					<div class="gdc-kpi-sub">
						<?php
						if ( null !== $gdc_log['lines'] ) {
							$gdc_lines_label = ! empty( $gdc_log['partial'] )
								/* translators: %s: number of log lines */
								? __( '%s lines (tail)', 'globus-debug-control' )
								/* translators: %s: number of log lines */
								: _n( '%s line', '%s lines', (int) $gdc_log['lines'], 'globus-debug-control' );

							echo esc_html(
								sprintf(
									$gdc_lines_label,
									number_format_i18n( (int) $gdc_log['lines'] )
								)
							);
						} else {
							esc_html_e( 'No log file', 'globus-debug-control' );
						}
						?>
					</div>
				</a>

				<a class="gdc-card gdc-kpi" href="<?php echo esc_url( GDC_UI::module_url( 'cron' ) ); ?>">
					<div class="gdc-kpi-label"><?php esc_html_e( 'Cron orphans', 'globus-debug-control' ); ?></div>
					<div class="gdc-kpi-n"><span class="gdc-stat <?php echo (int) $gdc['cron']['orphans'] > 0 ? 'gdc-tx-amber' : ''; ?>"><?php echo esc_html( number_format_i18n( (int) $gdc['cron']['orphans'] ) ); ?></span></div>
					<div class="gdc-kpi-sub">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of scheduled hooks */
								_n( '%s scheduled hook', '%s scheduled hooks', (int) $gdc['cron']['unique_hooks'], 'globus-debug-control' ),
								number_format_i18n( (int) $gdc['cron']['unique_hooks'] )
							)
						);
						?>
					</div>
				</a>

				<a class="gdc-card gdc-kpi" href="<?php echo esc_url( GDC_UI::module_url( 'transients' ) ); ?>">
					<div class="gdc-kpi-label"><?php esc_html_e( 'Expired transients', 'globus-debug-control' ); ?></div>
					<div class="gdc-kpi-n"><span class="gdc-stat <?php echo (int) $gdc['transients']['expired'] > 0 ? 'gdc-tx-amber' : ''; ?>"><?php echo esc_html( number_format_i18n( (int) $gdc['transients']['expired'] ) ); ?></span></div>
					<div class="gdc-kpi-sub">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of stored transients */
								_n( 'of %s stored transient', 'of %s stored transients', (int) $gdc['transients']['total'], 'globus-debug-control' ),
								number_format_i18n( (int) $gdc['transients']['total'] )
							)
						);
						?>
					</div>
				</a>

				<a class="gdc-card gdc-kpi" href="<?php echo esc_url( GDC_UI::module_url( 'autoloaded' ) ); ?>">
					<div class="gdc-kpi-label"><?php esc_html_e( 'Autoload payload', 'globus-debug-control' ); ?></div>
					<div class="gdc-kpi-n"><span class="gdc-stat"><?php echo esc_html( size_format( (int) $gdc['autoload']['total_size'] ) ); ?></span></div>
					<div class="gdc-kpi-sub">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of autoloaded options */
								_n( '%s autoloaded option', '%s autoloaded options', (int) $gdc['autoload']['count'], 'globus-debug-control' ),
								number_format_i18n( (int) $gdc['autoload']['count'] )
							)
						);
						?>
					</div>
				</a>
			</div>

			<div class="gdc-grid gdc-grid--2 gdc-mb-3h">
				<div class="gdc-card gdc-card-pad">
					<div class="gdc-section-head">
						<div class="gdc-fill">
							<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'Cron events, next 24 hours', 'globus-debug-control' ); ?></h2>
							<div class="gdc-fs-xs gdc-dim gdc-mt-xs"><?php esc_html_e( 'Scheduled events grouped in 3-hour buckets.', 'globus-debug-control' ); ?></div>
						</div>
						<?php echo GDC_UI::chip( number_format_i18n( array_sum( $gdc_charts['cron']['values'] ) ) . ' ' . __( 'events', 'globus-debug-control' ), 'blue' ); ?>
					</div>
					<?php if ( array_sum( $gdc_charts['cron']['values'] ) > 0 ) : ?>
						<div class="gdc-chart-box">
							<canvas
								data-gdc-chart="bar"
								data-label="<?php esc_attr_e( 'Events', 'globus-debug-control' ); ?>"
								data-labels="<?php echo esc_attr( (string) wp_json_encode( $gdc_charts['cron']['labels'] ) ); ?>"
								data-values="<?php echo esc_attr( (string) wp_json_encode( $gdc_charts['cron']['values'] ) ); ?>"></canvas>
						</div>
					<?php else : ?>
						<?php echo GDC_UI::empty_state( __( 'Nothing scheduled in the next 24 hours.', 'globus-debug-control' ), 'clock' ); ?>
					<?php endif; ?>
				</div>

				<div class="gdc-card gdc-card-pad">
					<div class="gdc-section-head">
						<div class="gdc-fill">
							<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'Heaviest autoloaded options', 'globus-debug-control' ); ?></h2>
							<div class="gdc-fs-xs gdc-dim gdc-mt-xs"><?php esc_html_e( 'Top rows that load on every request, in KB.', 'globus-debug-control' ); ?></div>
						</div>
						<?php echo GDC_UI::chip( __( 'Top 8', 'globus-debug-control' ), 'blue' ); ?>
					</div>
					<?php if ( ! empty( $gdc_charts['autoload']['values'] ) ) : ?>
						<div class="gdc-chart-box gdc-chart-box--wide">
							<canvas
								data-gdc-chart="bar"
								data-horizontal="1"
								data-label="<?php esc_attr_e( 'KB', 'globus-debug-control' ); ?>"
								data-labels="<?php echo esc_attr( (string) wp_json_encode( $gdc_charts['autoload']['labels'] ) ); ?>"
								data-values="<?php echo esc_attr( (string) wp_json_encode( $gdc_charts['autoload']['values'] ) ); ?>"></canvas>
						</div>
					<?php else : ?>
						<?php echo GDC_UI::empty_state( __( 'No autoloaded options found.', 'globus-debug-control' ), 'database' ); ?>
					<?php endif; ?>
				</div>
			</div>

			<div class="gdc-card gdc-card-pad gdc-mb-3h" id="gdc-health">
				<div class="gdc-status-head">
					<div class="gdc-status-main">
						<?php echo GDC_UI::gauge( (int) $gdc_health['score'], (string) $gdc_health['label'] ); ?>
						<div class="gdc-fill">
							<h2 class="gdc-section-title gdc-card-title gdc-fs-xl"><?php esc_html_e( 'Debug readiness', 'globus-debug-control' ); ?></h2>
							<div class="gdc-muted gdc-mt-2 gdc-fs-sm gdc-max-desc"><?php esc_html_e( 'Share of recommended debug settings already in place. Each check opens the screen where it can be fixed.', 'globus-debug-control' ); ?></div>
						</div>
					</div>
					<div class="gdc-status-stats">
						<div class="status-stat">
							<div class="gdc-stat gdc-stat--sm gdc-tx-green"><?php echo esc_html( (string) $gdc_health['active'] ); ?></div>
							<div class="gdc-dim gdc-fs-xs gdc-mt-1"><?php esc_html_e( 'Configured', 'globus-debug-control' ); ?></div>
						</div>
						<div class="status-stat">
							<div class="gdc-stat gdc-stat--sm"><?php echo esc_html( (string) $gdc_health['disabled'] ); ?></div>
							<div class="gdc-dim gdc-fs-xs gdc-mt-1"><?php esc_html_e( 'Off', 'globus-debug-control' ); ?></div>
						</div>
						<div class="status-stat">
							<div class="gdc-stat gdc-stat--sm gdc-tx-amber"><?php echo esc_html( (string) $gdc_health['attention'] ); ?></div>
							<div class="gdc-dim gdc-fs-xs gdc-mt-1"><?php esc_html_e( 'Needs attention', 'globus-debug-control' ); ?></div>
						</div>
					</div>
				</div>

				<div class="gdc-divider gdc-mt-4h"></div>

				<div class="gdc-statusgrid gdc-mt-4h">
					<?php foreach ( $gdc_health['groups'] as $gdc_group ) : ?>
						<div class="gdc-col gdc-g-1">
							<div class="gdc-fw-semibold gdc-fs-xs gdc-tx2 gdc-mb-2"><?php echo esc_html( (string) $gdc_group['title'] ); ?></div>
							<?php foreach ( $gdc_group['items'] as $gdc_item ) : ?>
								<?php echo GDC_UI::checklist_item( $gdc_item ); ?>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</div>

			<div class="gdc-card gdc-card-pad gdc-mb-3h" id="gdc-systeminfo">
				<div class="gdc-section-head">
					<div class="gdc-fill">
						<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'System information', 'globus-debug-control' ); ?></h2>
						<div class="gdc-fs-xs gdc-dim gdc-mt-xs"><?php esc_html_e( 'Everything this request runs with. Read-only.', 'globus-debug-control' ); ?></div>
					</div>
					<?php echo GDC_UI::chip( ! empty( $gdc['is_api'] ) ? __( 'API context', 'globus-debug-control' ) : __( 'Normal request', 'globus-debug-control' ), ! empty( $gdc['is_api'] ) ? 'amber' : 'blue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
				</div>

				<div class="gdc-sysinfo gdc-mt-4">
					<div class="gdc-sysinfo-group">
						<div class="gdc-sysinfo-title"><?php esc_html_e( 'Environment', 'globus-debug-control' ); ?></div>
						<?php
						echo GDC_UI::kv( __( 'Plugin version', 'globus-debug-control' ), esc_html( $gdc_version ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( __( 'WordPress', 'globus-debug-control' ), esc_html( $gdc_wp_ver ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( __( 'PHP', 'globus-debug-control' ), esc_html( PHP_VERSION ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.

						if ( '' !== (string) $gdc['system']['server_software'] ) {
							echo GDC_UI::kv( __( 'Server', 'globus-debug-control' ), esc_html( (string) $gdc['system']['server_software'] ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						}
						?>
					</div>

					<div class="gdc-sysinfo-group">
						<div class="gdc-sysinfo-title"><?php esc_html_e( 'Debug constants', 'globus-debug-control' ); ?></div>
						<?php
						echo GDC_UI::kv( 'WP_DEBUG', GDC_UI::bool_text( ! empty( $gdc['wp_config']['wp_debug'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( 'WP_DEBUG_DISPLAY', null === $gdc['wp_config']['wp_debug_display'] ? '<span class="gdc-dim">' . esc_html__( 'Not defined (default on)', 'globus-debug-control' ) . '</span>' : GDC_UI::bool_text( (bool) $gdc['wp_config']['wp_debug_display'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( 'WP_DEBUG_LOG', GDC_UI::bool_text( ! empty( $gdc['wp_config']['wp_debug_log'] ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( 'error_reporting', esc_html( (string) $gdc['system']['error_reporting'] ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						?>
					</div>

					<div class="gdc-sysinfo-group">
						<div class="gdc-sysinfo-title"><?php esc_html_e( 'Runtime', 'globus-debug-control' ); ?></div>
						<?php
						echo GDC_UI::kv( 'display_errors', '<code>' . esc_html( (string) $gdc['system']['display_errors'] ) . '</code>', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( 'log_errors', '<code>' . esc_html( (string) $gdc['system']['log_errors'] ) . '</code>', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( 'memory_limit', '<code>' . esc_html( (string) $gdc['system']['memory_limit'] ) . '</code>', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( 'max_execution_time', '<code>' . esc_html( (string) $gdc['system']['max_execution_time'] ) . '</code>', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						?>
					</div>

					<div class="gdc-sysinfo-group">
						<div class="gdc-sysinfo-title"><?php esc_html_e( 'Files and interception', 'globus-debug-control' ); ?></div>
						<?php
						echo GDC_UI::kv( __( 'MU dropin', 'globus-debug-control' ), GDC_UI::bool_text( ! empty( $gdc['mu']['installed'] ), ! empty( $gdc['mu']['installed'] ) ? __( 'Installed', 'globus-debug-control' ) : __( 'Not installed', 'globus-debug-control' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( __( 'Log file', 'globus-debug-control' ), '' !== (string) $gdc_log['path'] ? '<code>' . esc_html( (string) $gdc_log['path'] ) . '</code>' : esc_html__( 'Not configured', 'globus-debug-control' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						echo GDC_UI::kv( __( 'wp-config.php', 'globus-debug-control' ), GDC_UI::bool_text( ! empty( $gdc['wp_config']['writable'] ), ! empty( $gdc['wp_config']['writable'] ) ? __( 'Writable', 'globus-debug-control' ) : __( 'Read-only', 'globus-debug-control' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						?>
					</div>
				</div>
			</div>

			<div class="gdc-card gdc-card-pad">
				<h2 class="gdc-section-title gdc-card-title gdc-mb-3"><?php esc_html_e( 'Recent activity', 'globus-debug-control' ); ?></h2>

				<?php if ( null !== $gdc_last ) : ?>
					<div class="gdc-alert gdc-alert--danger gdc-mb-3">
						<p class="gdc-fw-semibold"><?php esc_html_e( 'Last fatal error', 'globus-debug-control' ); ?></p>
						<p class="gdc-mono gdc-fs-2xs"><?php echo esc_html( (string) $gdc_last['message'] ); ?></p>
						<?php if ( ! empty( $gdc_last['file'] ) ) : ?>
							<p class="gdc-mono gdc-fs-2xs gdc-mt-2"><?php echo esc_html( (string) $gdc_last['file'] . ':' . (int) ( $gdc_last['line'] ?? 0 ) ); ?></p>
						<?php endif; ?>
						<a class="gdc-btn gdc-btn--sm gdc-mt-2" href="<?php echo esc_url( GDC_UI::module_url( 'log' ) ); ?>">
							<?php echo GDC_UI::icon( 'code', 'gdc-ico--xs' ); ?>
							<?php esc_html_e( 'Open error log', 'globus-debug-control' ); ?>
						</a>
					</div>
				<?php else : ?>
					<?php echo GDC_UI::alert( '<strong>' . esc_html__( 'No fatal errors recorded.', 'globus-debug-control' ) . '</strong>', 'success' ); ?>
				<?php endif; ?>
			</div>

		</div>
	</div>
</div>
<?php
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped

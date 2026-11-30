<?php
/**
 * Settings module: plugin options, filtering, logging, early interception.
 *
 * Expects:
 * - $gdc_opts            Current plugin options.
 * - $gdc_opt             Option name used in field names.
 * - $gdc_log_path        Resolved log file path.
 * - $gdc_log_exists      Whether the log file exists.
 * - $gdc_log_size        Log file size in bytes.
 * - $gdc_mu_installed    Whether the mu-plugin dropin is installed.
 * - $gdc_is_api          Whether the current request runs in an API context.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- All dynamic output below comes from GDC_UI helpers, which escape internally.

$gdc_is_php8 = version_compare( PHP_VERSION, '8.0.0', '>=' );
$gdc_field   = $gdc_opt . '[';
?>
<div class="gdc-page" data-page="settings">
	<div class="gdc-pagehead">
		<div>
			<h1 class="gdc-pagehead-title"><?php esc_html_e( 'Settings', 'globus-debug-control' ); ?></h1>
			<div class="gdc-pagehead-sub"><?php esc_html_e( 'Filter PHP errors, control display and logging, and load the filter before other plugins. wp-config.php constants are on the WP_DEBUG screen.', 'globus-debug-control' ); ?></div>
		</div>
		<div class="gdc-pagehead-actions">
			<a class="gdc-btn gdc-btn--surface" href="<?php echo esc_url( GDC_UI::module_url( 'log' ) ); ?>">
				<?php echo GDC_UI::icon( 'code' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
				<?php esc_html_e( 'Open error log', 'globus-debug-control' ); ?>
			</a>
		</div>
	</div>

	<div class="gdc-settings-layout">
		<?php
		$gdc_nav          = GDC_UI::nav( 'settings' );
		$gdc_active_label = __( 'Settings', 'globus-debug-control' );
		require GDC_INCLUDES . '/ui/partials/snav.php';
		?>

		<div class="gdc-settings-content">
			<div class="gdc-dependency"><?php GDC_WpConfig_Debug::render_dependency_notice( 'settings' ); ?></div>

			<form method="post" action="options.php" id="gdc-settings-form">
				<?php settings_fields( 'globus_debug_control' ); ?>

				<div class="gdc-grid gdc-grid--2 gdc-mb-3h">

					<div class="gdc-card gdc-card-pad" id="gdc-setting-enabled">
						<div class="gdc-section-head">
							<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'Plugin status', 'globus-debug-control' ); ?></h2>
							<?php echo GDC_UI::chip( ! empty( $gdc_opts['enabled'] ) ? __( 'Active', 'globus-debug-control' ) : __( 'Paused', 'globus-debug-control' ), ! empty( $gdc_opts['enabled'] ) ? 'green' : 'amber' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
						</div>

						<?php
						echo GDC_UI::switch_row(
							$gdc_field . 'enabled]',
							! empty( $gdc_opts['enabled'] ),
							__( 'Enable debug control', 'globus-debug-control' ),
							__( 'When disabled, the plugin does not change PHP or WordPress behaviour.', 'globus-debug-control' ),
							array( 'id' => 'gdc-opt-enabled' )
						); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						?>

						<div class="gdc-divider gdc-mt-auto">
							<div class="gdc-row gdc-g-2h gdc-row--wrap">
								<?php echo GDC_UI::status_chip( GDC_WpConfig_Debug::is_wp_debug_on(), 'WP_DEBUG ON', 'WP_DEBUG OFF' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
								<?php echo GDC_UI::status_chip( GDC_WpConfig_Debug::is_wp_debug_log_on(), 'WP_DEBUG_LOG ON', 'WP_DEBUG_LOG OFF' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
								<?php echo GDC_UI::status_chip( ! empty( $gdc_opts['log_enabled'] ), __( 'Plugin logging on', 'globus-debug-control' ), __( 'Plugin logging off', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
							</div>
							<?php if ( ! GDC_WpConfig_Debug::is_wp_debug_on() ) : ?>
								<p class="gdc-field-desc gdc-mt-2"><?php esc_html_e( 'Error filtering has no effect while WP_DEBUG is off.', 'globus-debug-control' ); ?></p>
							<?php endif; ?>
						</div>
					</div>

					<div class="gdc-card gdc-card-pad" id="gdc-setting-filtering">
						<h2 class="gdc-section-title gdc-card-title gdc-mb-3"><?php esc_html_e( 'Error filtering', 'globus-debug-control' ); ?></h2>
						<p class="gdc-field-desc gdc-mb-2h"><?php esc_html_e( 'Selected types are neither displayed nor logged. Fatal errors are always visible.', 'globus-debug-control' ); ?></p>

						<?php
						echo GDC_UI::switch_row(
							$gdc_field . 'suppress_notices]',
							! empty( $gdc_opts['suppress_notices'] ),
							'E_NOTICE',
							__( 'Notices. Also hides E_USER_NOTICE.', 'globus-debug-control' ),
							array( 'id' => 'gdc-opt-notices' )
						); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.

						echo GDC_UI::switch_row(
							$gdc_field . 'suppress_deprecated]',
							! empty( $gdc_opts['suppress_deprecated'] ),
							'E_DEPRECATED',
							__( 'Deprecated code. Also hides E_USER_DEPRECATED.', 'globus-debug-control' ),
							array(
								'id'    => 'gdc-opt-deprecated',
								'color' => 'green',
							)
						); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.

						echo GDC_UI::switch_row(
							$gdc_field . 'suppress_warnings]',
							! empty( $gdc_opts['suppress_warnings'] ),
							'E_WARNING',
							__( 'Warnings. Also hides E_USER_WARNING. Use with caution.', 'globus-debug-control' ),
							array(
								'id'    => 'gdc-opt-warnings',
								'color' => 'amber',
							)
						); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.

						echo GDC_UI::switch_row(
							$gdc_field . 'suppress_strict]',
							! empty( $gdc_opts['suppress_strict'] ),
							'E_STRICT',
							$gdc_is_php8
								? __( 'Not available in PHP 8.0 and newer.', 'globus-debug-control' )
								: __( 'Legacy strict standards messages.', 'globus-debug-control' ),
							array(
								'id'       => 'gdc-opt-strict',
								'disabled' => $gdc_is_php8,
							)
						); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						?>
					</div>

					<div class="gdc-card gdc-card-pad" id="gdc-setting-display">
						<h2 class="gdc-section-title gdc-card-title gdc-mb-3"><?php esc_html_e( 'Display', 'globus-debug-control' ); ?></h2>

						<label class="gdc-field" for="gdc-opt-display-mode">
							<?php echo GDC_UI::field_label( __( 'display_errors mode', 'globus-debug-control' ), __( 'Controls on-screen error output. API contexts always disable display.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
							<select class="gdc-input" id="gdc-opt-display-mode" name="<?php echo esc_attr( $gdc_field . 'display_errors_mode]' ); ?>">
								<option value="inherit" <?php selected( $gdc_opts['display_errors_mode'], 'inherit' ); ?>><?php esc_html_e( 'Inherit from WP_DEBUG_DISPLAY', 'globus-debug-control' ); ?></option>
								<option value="on" <?php selected( $gdc_opts['display_errors_mode'], 'on' ); ?>><?php esc_html_e( 'Always on', 'globus-debug-control' ); ?></option>
								<option value="off" <?php selected( $gdc_opts['display_errors_mode'], 'off' ); ?>><?php esc_html_e( 'Always off', 'globus-debug-control' ); ?></option>
							</select>
						</label>

						<div class="gdc-divider">
							<?php
							echo GDC_UI::switch_row(
								$gdc_field . 'remove_php_error_bodyclass]',
								! empty( $gdc_opts['remove_php_error_bodyclass'] ),
								__( 'Remove the php-error body class', 'globus-debug-control' ),
								__( 'WordPress adds this class when errors are detected. It can break theme styling.', 'globus-debug-control' ),
								array( 'id' => 'gdc-opt-bodyclass' )
							); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							?>
						</div>

						<div id="gdc-setting-api">
							<?php
							echo GDC_UI::switch_row(
								$gdc_field . 'force_in_api_contexts]',
								! empty( $gdc_opts['force_in_api_contexts'] ),
								__( 'Show errors in API contexts', 'globus-debug-control' ),
								__( 'By default, display is disabled for AJAX, REST, Cron and CLI requests.', 'globus-debug-control' ),
								array( 'id' => 'gdc-opt-api' )
							); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							?>
						</div>
					</div>

					<div class="gdc-card gdc-card-pad" id="gdc-setting-logging">
						<div class="gdc-section-head">
							<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'Logging', 'globus-debug-control' ); ?></h2>
							<?php echo GDC_UI::chip( $gdc_log_exists ? size_format( (int) $gdc_log_size ) : __( 'No file', 'globus-debug-control' ), $gdc_log_exists ? 'blue' : 'amber' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
						</div>

						<?php
						echo GDC_UI::switch_row(
							$gdc_field . 'log_enabled]',
							! empty( $gdc_opts['log_enabled'] ),
							__( 'Enable error logging', 'globus-debug-control' ),
							__( 'Writes PHP errors to the log file below.', 'globus-debug-control' ),
							array(
								'id'    => 'gdc-opt-log-enabled',
								'color' => 'green',
							)
						); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						?>

						<label class="gdc-field gdc-mt-2h" for="gdc-opt-log-path" id="gdc-setting-logpath">
							<?php echo GDC_UI::field_label( __( 'Log file path', 'globus-debug-control' ), __( 'Absolute path, or a path relative to wp-content. Leave empty for auto-detection.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
							<input class="gdc-input gdc-input--mono" type="text" id="gdc-opt-log-path" name="<?php echo esc_attr( $gdc_field . 'log_path]' ); ?>" value="<?php echo esc_attr( (string) $gdc_opts['log_path'] ); ?>" placeholder="<?php esc_attr_e( 'Leave empty for auto-detection', 'globus-debug-control' ); ?>" />
							<span class="gdc-field-desc">
								<?php
								if ( '' !== $gdc_log_path ) {
									echo esc_html( $gdc_log_path );
									echo $gdc_log_exists ? '' : ' &middot; ' . esc_html__( 'file does not exist yet', 'globus-debug-control' );
								} else {
									esc_html_e( 'Not configured.', 'globus-debug-control' );
								}
								?>
							</span>
						</label>

						<label class="gdc-field" for="gdc-opt-log-size" id="gdc-setting-logsize">
							<?php echo GDC_UI::field_label( __( 'Maximum log size', 'globus-debug-control' ), __( 'When exceeded, the file is rotated with a date suffix and a new one is created.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
							<span class="gdc-field-box">
								<input class="gdc-input" type="number" id="gdc-opt-log-size" name="<?php echo esc_attr( $gdc_field . 'log_max_size_mb]' ); ?>" value="<?php echo esc_attr( (string) $gdc_opts['log_max_size_mb'] ); ?>" min="1" max="100" step="1" />
								<span class="gdc-field-suffix"><?php esc_html_e( 'MB', 'globus-debug-control' ); ?></span>
							</span>
						</label>

						<label class="gdc-field" for="gdc-opt-log-refresh" id="gdc-setting-logrefresh">
							<?php echo GDC_UI::field_label( __( 'Live tail refresh', 'globus-debug-control' ), __( 'How often the Error Log polls for new lines while Live tail is on.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
							<select class="gdc-input" id="gdc-opt-log-refresh" name="<?php echo esc_attr( $gdc_field . 'log_refresh_interval]' ); ?>">
								<option value="0" <?php selected( (int) $gdc_opts['log_refresh_interval'], 0 ); ?>><?php esc_html_e( 'Off', 'globus-debug-control' ); ?></option>
								<option value="3" <?php selected( (int) $gdc_opts['log_refresh_interval'], 3 ); ?>><?php esc_html_e( '3 seconds', 'globus-debug-control' ); ?></option>
								<option value="5" <?php selected( (int) $gdc_opts['log_refresh_interval'], 5 ); ?>><?php esc_html_e( '5 seconds', 'globus-debug-control' ); ?></option>
								<option value="10" <?php selected( (int) $gdc_opts['log_refresh_interval'], 10 ); ?>><?php esc_html_e( '10 seconds', 'globus-debug-control' ); ?></option>
							</select>
						</label>

						<label class="gdc-field" for="gdc-opt-http-limit" id="gdc-setting-httplimit">
							<?php echo GDC_UI::field_label( __( 'HTTP log limit', 'globus-debug-control' ), __( 'How many outgoing HTTP requests the HTTP Log keeps before dropping the oldest.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
							<span class="gdc-field-box">
								<input class="gdc-input" type="number" id="gdc-opt-http-limit" name="<?php echo esc_attr( $gdc_field . 'http_log_max_entries]' ); ?>" value="<?php echo esc_attr( (string) $gdc_opts['http_log_max_entries'] ); ?>" min="50" max="2000" step="1" />
								<span class="gdc-field-suffix"><?php esc_html_e( 'entries', 'globus-debug-control' ); ?></span>
							</span>
						</label>

						<label class="gdc-field" for="gdc-opt-fatal-days" id="gdc-setting-fataldays">
							<?php echo GDC_UI::field_label( __( 'Fatal history retention', 'globus-debug-control' ), __( 'Days of fatal errors kept on the Error Log screen. Zero keeps entries until the 50-row cap.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
							<span class="gdc-field-box">
								<input class="gdc-input" type="number" id="gdc-opt-fatal-days" name="<?php echo esc_attr( $gdc_field . 'fatal_history_days]' ); ?>" value="<?php echo esc_attr( (string) $gdc_opts['fatal_history_days'] ); ?>" min="0" max="3650" step="1" />
								<span class="gdc-field-suffix"><?php esc_html_e( 'days', 'globus-debug-control' ); ?></span>
							</span>
						</label>
					</div>

					<div class="gdc-card gdc-card-pad" id="gdc-setting-fatalemail">
						<h2 class="gdc-section-title gdc-card-title gdc-mb-3"><?php esc_html_e( 'Fatal email alerts', 'globus-debug-control' ); ?></h2>

						<?php
						$gdc_mail_circuit = (int) get_option( 'gdc_fatal_mail_circuit', 0 );

						if ( $gdc_mail_circuit > 0 ) :
							?>
							<div class="gdc-alert gdc-alert--warning gdc-alert--compact gdc-mb-3">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: date and time */
										__( 'Alerts were disabled after three consecutive send failures on %s. Fix the mail configuration, then enable alerts again.', 'globus-debug-control' ),
										gmdate( 'Y-m-d H:i:s', $gdc_mail_circuit )
									)
								);
								?>
							</div>
							<?php
						endif;

						echo GDC_UI::switch_row(
							$gdc_field . 'fatal_email_enabled]',
							! empty( $gdc_opts['fatal_email_enabled'] ),
							__( 'Email me on fatal errors', 'globus-debug-control' ),
							__( 'One email per unique fatal error, limited per hour.', 'globus-debug-control' ),
							array( 'id' => 'gdc-opt-fatal-email' )
						); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						?>

						<label class="gdc-field gdc-mt-2h" for="gdc-opt-fatal-recipient">
							<?php echo GDC_UI::field_label( __( 'Recipient', 'globus-debug-control' ), __( 'Leave empty to use the site administrator email.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
							<input class="gdc-input" type="email" id="gdc-opt-fatal-recipient" name="<?php echo esc_attr( $gdc_field . 'fatal_email_recipient]' ); ?>" value="<?php echo esc_attr( (string) $gdc_opts['fatal_email_recipient'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email', '' ) ); ?>">
						</label>

						<label class="gdc-field gdc-mt-2h" for="gdc-opt-fatal-max">
							<?php echo GDC_UI::field_label( __( 'Maximum alerts per hour', 'globus-debug-control' ), __( 'Stops an error loop from flooding the inbox.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
							<span class="gdc-field-box">
								<input class="gdc-input" type="number" id="gdc-opt-fatal-max" name="<?php echo esc_attr( $gdc_field . 'fatal_email_max_per_hour]' ); ?>" value="<?php echo esc_attr( (string) $gdc_opts['fatal_email_max_per_hour'] ); ?>" min="1" max="50" step="1">
								<span class="gdc-field-suffix"><?php esc_html_e( 'per hour', 'globus-debug-control' ); ?></span>
							</span>
						</label>

						<div class="gdc-divider gdc-mt-3">
							<button type="button" id="gdc-fatal-mail-test" class="gdc-btn gdc-btn--surface gdc-btn--sm">
								<?php echo GDC_UI::icon( 'mail', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
								<?php esc_html_e( 'Send test email', 'globus-debug-control' ); ?>
							</button>
							<span class="gdc-dim gdc-fs-2xs gdc-ml-1"><?php esc_html_e( 'Uses the saved recipient, so save changes first.', 'globus-debug-control' ); ?></span>
						</div>
					</div>

					<div class="gdc-card gdc-card-pad" id="gdc-setting-mu">
						<div class="gdc-section-head">
							<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'Early interception', 'globus-debug-control' ); ?></h2>
							<?php echo GDC_UI::chip( $gdc_mu_installed ? __( 'Installed', 'globus-debug-control' ) : __( 'Not installed', 'globus-debug-control' ), $gdc_mu_installed ? 'green' : 'amber' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
						</div>

						<?php
						echo GDC_UI::switch_row(
							$gdc_field . 'install_mu_dropin]',
							! empty( $gdc_opts['install_mu_dropin'] ),
							__( 'Install the mu-plugin dropin', 'globus-debug-control' ),
							__( 'Loads the error filter before regular plugins, so errors from plugins loaded earlier are intercepted too.', 'globus-debug-control' ),
							array(
								'id'    => 'gdc-opt-mu',
								'color' => 'green',
							)
						); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
						?>
						<div class="gdc-divider gdc-fs-xs">
							<?php echo GDC_UI::kv( __( 'Dropin file', 'globus-debug-control' ), '<code>' . esc_html( 'gdc-early-loader.php' ) . '</code> &middot; <code>wp-content/mu-plugins/</code>', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
						</div>
					</div>
				</div>

				<div class="gdc-card gdc-card-pad" id="gdc-setting-system">
					<div class="gdc-section-head">
						<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'System information', 'globus-debug-control' ); ?></h2>
						<?php echo GDC_UI::chip( $gdc_is_api ? __( 'API context', 'globus-debug-control' ) : __( 'Normal request', 'globus-debug-control' ), $gdc_is_api ? 'amber' : 'blue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
					</div>

					<div class="gdc-grid gdc-grid--2">
						<div class="gdc-col gdc-g-2">
							<?php
							echo GDC_UI::kv( __( 'Plugin version', 'globus-debug-control' ), esc_html( (string) $gdc_version ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							echo GDC_UI::kv( __( 'PHP version', 'globus-debug-control' ), esc_html( PHP_VERSION ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							echo GDC_UI::kv( 'WP_DEBUG', GDC_UI::bool_text( defined( 'WP_DEBUG' ) && WP_DEBUG ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							echo GDC_UI::kv( 'WP_DEBUG_DISPLAY', GDC_UI::bool_text( defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							echo GDC_UI::kv( 'WP_DEBUG_LOG', GDC_UI::bool_text( GDC_WpConfig_Debug::is_wp_debug_log_on() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							?>
						</div>
						<div class="gdc-col gdc-g-2">
							<?php
							// phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,PluginCheck.CodeAnalysis.PHPErrorReporting.DirectErrorReportingCall -- Read-only diagnostic display, not a runtime change.
							$gdc_error_level = error_reporting();
							echo GDC_UI::kv( __( 'error_reporting', 'globus-debug-control' ), esc_html( (string) $gdc_error_level ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							echo GDC_UI::kv( 'display_errors', '<code>' . esc_html( (string) ini_get( 'display_errors' ) ) . '</code>', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							echo GDC_UI::kv( 'log_errors', '<code>' . esc_html( (string) ini_get( 'log_errors' ) ) . '</code>', true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							echo GDC_UI::kv( __( 'MU dropin', 'globus-debug-control' ), GDC_UI::bool_text( $gdc_mu_installed, $gdc_mu_installed ? __( 'Installed', 'globus-debug-control' ) : __( 'Not installed', 'globus-debug-control' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							echo GDC_UI::kv( __( 'Log file', 'globus-debug-control' ), '' !== $gdc_log_path ? '<code>' . esc_html( $gdc_log_path ) . '</code>' : esc_html__( 'Not configured', 'globus-debug-control' ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
							?>
						</div>
					</div>
				</div>

				<div class="gdc-settings-actions">
					<span class="gdc-unsaved-label" data-gdc-unsaved hidden><?php esc_html_e( 'Unsaved changes', 'globus-debug-control' ); ?></span>
					<span class="gdc-dim gdc-fs-xs"><?php esc_html_e( 'Changes are stored in a single option and sanitized on save.', 'globus-debug-control' ); ?></span>
					<button type="submit" class="gdc-btn gdc-btn--pri">
						<?php echo GDC_UI::icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<?php esc_html_e( 'Save changes', 'globus-debug-control' ); ?>
					</button>
				</div>
			</form>

			<div class="gdc-card gdc-card-pad gdc-mt-3h" id="gdc-setting-portability">
				<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'Export and import', 'globus-debug-control' ); ?></h2>
				<p class="gdc-field-desc gdc-mt-2"><?php esc_html_e( 'Move these settings to another site as a JSON file. Import only applies options that exist in the current plugin version.', 'globus-debug-control' ); ?></p>

				<div class="gdc-row gdc-g-3 gdc-row--wrap gdc-mt-2">
					<a class="gdc-btn gdc-btn--surface" href="<?php echo esc_url( wp_nonce_url( GDC_UI::module_url( 'settings', array( 'gdc_export_settings' => '1' ) ), 'gdc_settings_export' ) ); ?>">
						<?php echo GDC_UI::icon( 'cloud-download', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<?php esc_html_e( 'Download JSON', 'globus-debug-control' ); ?>
					</a>

					<form method="post" enctype="multipart/form-data" class="gdc-row gdc-g-2 gdc-row--wrap">
						<?php wp_nonce_field( 'gdc_settings_import' ); ?>
						<input type="hidden" name="gdc_import_settings" value="1">
						<input type="file" name="gdc_settings_file" accept="application/json,.json" required>
						<button type="submit" class="gdc-btn gdc-btn--surface">
							<?php echo GDC_UI::icon( 'upload', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							<?php esc_html_e( 'Import JSON', 'globus-debug-control' ); ?>
						</button>
					</form>
				</div>
			</div>
		</div>
	</div>
</div>
<?php
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped


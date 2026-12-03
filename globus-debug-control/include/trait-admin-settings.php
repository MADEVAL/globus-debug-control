<?php
/**
 * GLOBUS Debug Control - Admin Settings Trait
 *
 * Registers WordPress settings, sanitizes input, and renders
 * all settings field callbacks for the plugin options page.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait GDC_Admin_Settings {

	/**
	 * Registers the plugin option with the WordPress Settings API.
	 *
	 * The admin UI renders its own form, so no settings sections or fields are
	 * registered here; options.php still handles the nonce, capability and
	 * redirect for the custom form.
	 */
	public function register_settings() {
		register_setting(
			'globus_debug_control',
			self::OPT,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'autoload'          => false,
			)
		);

		add_filter( 'option_page_capability_globus_debug_control', array( $this, 'option_page_capability' ) );
	}

	/**
	 * Makes options.php honour the filterable management capability.
	 *
	 * @return string Capability required to save the settings form.
	 */
	public function option_page_capability(): string {
		return self::manage_capability( 'settings' );
	}

	/**
	 * AJAX handler: toggles a single boolean option without touching the rest.
	 *
	 * Used by the Overview master switch. Only an allowlist of side-effect free
	 * keys is accepted; everything else keeps going through the settings form.
	 */
	public function ajax_toggle_setting(): void {
		check_ajax_referer( 'gdc_admin' );

		if ( ! current_user_can( self::manage_capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'globus-debug-control' ) ), 403 );
		}

		$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';

		if ( ! in_array( $key, array( 'enabled', 'log_enabled' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown setting.', 'globus-debug-control' ) ), 400 );
		}

		$value   = ! empty( $_POST['value'] ) ? 1 : 0;
		$options = $this->update_options( array( $key => $value ) );

		wp_send_json_success(
			array(
				'key'   => $key,
				'value' => (int) $options[ $key ],
			)
		);
	}

	/**
	 * Returns the settings export payload.
	 *
	 * @return array<string, mixed>
	 */
	public function export_payload(): array {
		return array(
			'plugin'      => 'globus-debug-control',
			'version'     => \Globus_Debug_Control::version(),
			'exported_at' => gmdate( 'c' ),
			'options'     => $this->get_options(),
		);
	}

	/**
	 * Returns the nonced settings export URL.
	 *
	 * @return string
	 */
	public function settings_export_url(): string {
		return wp_nonce_url(
			GDC_UI::module_url( 'settings', array( 'gdc_export_settings' => '1' ) ),
			'gdc_settings_export'
		);
	}

	/**
	 * Streams the current settings as a JSON download.
	 */
	public function handle_settings_export(): void {
		if ( ! isset( $_GET['gdc_export_settings'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
			return;
		}

		check_admin_referer( 'gdc_settings_export' );

		if ( ! current_user_can( self::manage_capability() ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'globus-debug-control' ) );
		}

		$json = (string) wp_json_encode( $this->export_payload(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="globus-debug-control-settings-' . gmdate( 'Ymd-His' ) . '.json"' );
		header( 'Content-Length: ' . strlen( $json ) );
		header( 'Pragma: no-cache' );
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON export.
		exit;
	}

	/**
	 * Handles the settings import form.
	 */
	public function handle_settings_import(): void {
		if ( ! isset( $_POST['gdc_import_settings'] ) ) {
			return;
		}

		check_admin_referer( 'gdc_settings_import' );

		if ( ! current_user_can( self::manage_capability() ) ) {
			return;
		}

		$file = isset( $_FILES['gdc_settings_file'] ) && is_array( $_FILES['gdc_settings_file'] )
			? $_FILES['gdc_settings_file'] // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Uploaded file array.
			: array();

		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;

		if ( '' === $tmp || ! is_readable( $tmp ) || $size > 1048576 ) {
			wp_safe_redirect( GDC_UI::module_url( 'settings', array( 'gdc_settings_import_error' => 'file' ) ) );
			exit;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading the uploaded settings file.
		$json   = @file_get_contents( $tmp );
		$result = is_string( $json ) ? $this->import_settings_json( $json ) : new \WP_Error( 'gdc_import_read', __( 'The file could not be read.', 'globus-debug-control' ) );

		if ( is_wp_error( $result ) ) {
			wp_safe_redirect( GDC_UI::module_url( 'settings', array( 'gdc_settings_import_error' => 'invalid' ) ) );
			exit;
		}

		wp_safe_redirect( GDC_UI::module_url( 'settings', array( 'gdc_settings_imported' => '1' ) ) );
		exit;
	}

	/**
	 * Imports a JSON settings document.
	 *
	 * Only keys declared in the option schema are applied; unknown keys are
	 * ignored, and every value passes the normal settings sanitizer.
	 *
	 * @param string $json Raw JSON document.
	 * @return array<string, mixed>|\WP_Error Clean options or an error.
	 */
	public function import_settings_json( string $json ) {
		$data = json_decode( $json, true );

		if ( ! is_array( $data ) || ! isset( $data['options'] ) || ! is_array( $data['options'] ) ) {
			return new \WP_Error( 'gdc_import_invalid', __( 'This is not a valid GLOBUS Debug Control settings file.', 'globus-debug-control' ) );
		}

		$known = array_intersect_key( $data['options'], GDC_Options_Schema::defaults() );

		if ( empty( $known ) ) {
			return new \WP_Error( 'gdc_import_empty', __( 'The settings file does not contain any known options.', 'globus-debug-control' ) );
		}

		return $this->update_options( $known );
	}

	/**
	 * Sanitises and validates raw settings form input.
	 *
	 * Input arrives slashed from options.php, so values are unslashed first.
	 * Programmatic updates (abilities, AJAX) use sanitize_options_array()
	 * directly to avoid stripping backslashes a second time.
	 *
	 * @param mixed $input Raw value from the settings form.
	 * @return array<string, mixed> Clean, validated options array.
	 */
	public function sanitize_options( $input ): array {
		if ( ! is_array( $input ) ) {
			return $this->defaults();
		}

		return $this->sanitize_options_array( $input, true );
	}

	/**
	 * Validates an options array without assuming form input.
	 *
	 * @param array<string, mixed> $input     Option values.
	 * @param bool                 $from_post Whether the values are slashed POST data.
	 * @return array<string, mixed> Clean, validated options array.
	 */
	private function sanitize_options_array( array $input, bool $from_post ): array {
		$output = $this->defaults();

		$bool_fields = GDC_Options_Schema::bool_keys();

		foreach ( $bool_fields as $field ) {
			$output[ $field ] = isset( $input[ $field ] ) ? 1 : 0;
		}

		if ( isset( $input['display_errors_mode'] ) ) {
			$raw  = $from_post ? wp_unslash( $input['display_errors_mode'] ) : $input['display_errors_mode'];
			$mode = sanitize_text_field( (string) $raw );
			if ( in_array( $mode, array( 'inherit', 'on', 'off' ), true ) ) {
				$output['display_errors_mode'] = $mode;
			}
		}

		if ( isset( $input['log_path'] ) ) {
			$raw  = $from_post ? wp_unslash( $input['log_path'] ) : $input['log_path'];
			$path = sanitize_text_field( (string) $raw );

			// Reject traversal and restrict option paths to WP_CONTENT_DIR/*.log:
			// a "log" pointing at wp-config.php could be truncated by Clear Log.
			$output['log_path'] = $this->sanitize_option_log_path( $path );
		}

		if ( isset( $input['log_max_size_mb'] ) ) {
			$output['log_max_size_mb'] = max( 1, min( 100, (int) $input['log_max_size_mb'] ) );
		}

		if ( isset( $input['http_log_max_entries'] ) ) {
			$output['http_log_max_entries'] = max( 50, min( 2000, (int) $input['http_log_max_entries'] ) );
		}

		if ( isset( $input['cron_log_max_entries'] ) ) {
			$output['cron_log_max_entries'] = max( 50, min( 2000, (int) $input['cron_log_max_entries'] ) );
		}

		if ( isset( $input['fatal_history_days'] ) ) {
			$output['fatal_history_days'] = max( 0, min( 3650, (int) $input['fatal_history_days'] ) );
		}

		if ( isset( $input['fatal_email_recipient'] ) ) {
			$raw   = $from_post ? wp_unslash( $input['fatal_email_recipient'] ) : $input['fatal_email_recipient'];
			$email = sanitize_email( (string) $raw );

			$output['fatal_email_recipient'] = is_email( $email ) ? $email : '';
		}

		if ( isset( $input['fatal_email_max_per_hour'] ) ) {
			$output['fatal_email_max_per_hour'] = max( 1, min( 50, (int) $input['fatal_email_max_per_hour'] ) );
		}

		if ( isset( $input['log_refresh_interval'] ) ) {
			$interval = (int) $input['log_refresh_interval'];

			$output['log_refresh_interval'] = in_array( $interval, array( 0, 3, 5, 10 ), true )
				? $interval
				: (int) GDC_Options_Schema::definitions()['log_refresh_interval']['default'];
		}

		return $output;
	}
}

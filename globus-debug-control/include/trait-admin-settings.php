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

		if ( isset( $input['log_refresh_interval'] ) ) {
			$interval = (int) $input['log_refresh_interval'];

			$output['log_refresh_interval'] = in_array( $interval, array( 0, 3, 5, 10 ), true )
				? $interval
				: (int) GDC_Options_Schema::definitions()['log_refresh_interval']['default'];
		}

		return $output;
	}
}

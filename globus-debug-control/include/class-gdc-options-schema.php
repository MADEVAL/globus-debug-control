<?php
/**
 * GLOBUS Debug Control - Options schema
 *
 * Single source of truth for plugin option keys, types and defaults. The
 * runtime defaults, the settings sanitizer and the abilities API all read
 * from this class.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declarative plugin option schema.
 *
 * @package GlobusDebugControl
 */
final class GDC_Options_Schema {

	/**
	 * Returns every option definition.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function definitions(): array {
		return array(
			'enabled'                    => array(
				'type'        => 'boolean',
				'default'     => true,
				'description' => static function () {
					return __( 'GLOBUS error handling: apply error filtering, logging and display settings. When off, WordPress defaults apply.', 'globus-debug-control' );
				},
			),
			'suppress_notices'           => array(
				'type'        => 'boolean',
				'default'     => true,
				'description' => static function () {
					return __( 'Suppress E_NOTICE and E_USER_NOTICE.', 'globus-debug-control' );
				},
			),
			'suppress_deprecated'        => array(
				'type'        => 'boolean',
				'default'     => true,
				'description' => static function () {
					return __( 'Suppress E_DEPRECATED and E_USER_DEPRECATED.', 'globus-debug-control' );
				},
			),
			'suppress_warnings'          => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => static function () {
					return __( 'Suppress E_WARNING and E_USER_WARNING.', 'globus-debug-control' );
				},
			),
			'suppress_strict'            => array(
				'type'        => 'boolean',
				'default'     => true,
				'description' => static function () {
					return __( 'Suppress E_STRICT (PHP below 8.0 only).', 'globus-debug-control' );
				},
			),
			'display_errors_mode'        => array(
				'type'        => 'string',
				'default'     => 'inherit',
				'enum'        => array( 'inherit', 'on', 'off' ),
				'description' => static function () {
					return __( 'On-screen error display: inherit from WP_DEBUG_DISPLAY, always on, or always off.', 'globus-debug-control' );
				},
			),
			'log_enabled'                => array(
				'type'        => 'boolean',
				'default'     => true,
				'description' => static function () {
					return __( 'Write PHP errors and error_log() calls to the log file. Disabling also points error_log at the OS null device.', 'globus-debug-control' );
				},
			),
			'log_path'                   => array(
				'type'        => 'string',
				'default'     => '',
				'description' => static function () {
					return __( 'Absolute log file path inside wp-content, or a path relative to wp-content. Empty uses WP_DEBUG_LOG or wp-content/debug.log.', 'globus-debug-control' );
				},
			),
			'log_max_size_mb'            => array(
				'type'        => 'integer',
				'default'     => 10,
				'minimum'     => 1,
				'maximum'     => 100,
				'description' => static function () {
					return __( 'Rotate the log file when it exceeds this size in megabytes.', 'globus-debug-control' );
				},
			),
			'log_refresh_interval'       => array(
				'type'        => 'integer',
				'default'     => 5,
				'enum'        => array( 0, 3, 5, 10 ),
				'description' => static function () {
					return __( 'Seconds between Live tail polls in the error log. Zero turns auto-refresh off.', 'globus-debug-control' );
				},
			),
			'http_log_max_entries'       => array(
				'type'        => 'integer',
				'default'     => 100,
				'minimum'     => 50,
				'maximum'     => 2000,
				'description' => static function () {
					return __( 'Maximum number of outgoing HTTP requests kept in the HTTP log.', 'globus-debug-control' );
				},
			),
			'cron_log_max_entries'       => array(
				'type'        => 'integer',
				'default'     => 100,
				'minimum'     => 50,
				'maximum'     => 2000,
				'description' => static function () {
					return __( 'Maximum number of WP-Cron runs kept in the cron run log.', 'globus-debug-control' );
				},
			),
			'fatal_history_days'         => array(
				'type'        => 'integer',
				'default'     => 30,
				'minimum'     => 0,
				'maximum'     => 3650,
				'description' => static function () {
					return __( 'How many days of fatal errors to keep in the fatal history. Zero keeps entries until the 50-row cap.', 'globus-debug-control' );
				},
			),
			'fatal_email_enabled'        => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => static function () {
					return __( 'Send an email when a fatal error is recorded.', 'globus-debug-control' );
				},
			),
			'fatal_email_recipient'      => array(
				'type'        => 'string',
				'default'     => '',
				'description' => static function () {
					return __( 'Fatal alert recipient. Empty uses the site administrator email.', 'globus-debug-control' );
				},
			),
			'fatal_email_max_per_hour'   => array(
				'type'        => 'integer',
				'default'     => 5,
				'minimum'     => 1,
				'maximum'     => 50,
				'description' => static function () {
					return __( 'Maximum fatal alert emails sent per hour.', 'globus-debug-control' );
				},
			),
			'remove_php_error_bodyclass' => array(
				'type'        => 'boolean',
				'default'     => true,
				'description' => static function () {
					return __( 'Remove the php-error CSS class from body.', 'globus-debug-control' );
				},
			),
			'force_in_api_contexts'      => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => static function () {
					return __( 'Keep error display enabled in AJAX, REST, cron and CLI contexts.', 'globus-debug-control' );
				},
			),
			'install_mu_dropin'          => array(
				'type'        => 'boolean',
				'default'     => false,
				'description' => static function () {
					return __( 'Install the early-loader mu-plugin dropin so settings apply before regular plugins load.', 'globus-debug-control' );
				},
			),
		);
	}

	/**
	 * Returns default values keyed by option name.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array();

		foreach ( self::definitions() as $key => $definition ) {
			$defaults[ $key ] = $definition['default'];
		}

		return $defaults;
	}

	/**
	 * Returns option keys stored as booleans.
	 *
	 * @return string[]
	 */
	public static function bool_keys(): array {
		$keys = array();

		foreach ( self::definitions() as $key => $definition ) {
			if ( 'boolean' === $definition['type'] ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}
}

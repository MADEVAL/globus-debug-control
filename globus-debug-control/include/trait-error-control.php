<?php
/**
 * GLOBUS Debug Control - Error Control Trait
 *
 * Handles all runtime error-reporting and log configuration:
 * suppress mask, display_errors, log rotation, and API-context detection.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait GDC_Error_Control {

	// -------------------------------------------------------------------------
	// Bootstrap / lifecycle
	// -------------------------------------------------------------------------

	/**
	 * Applies error control settings at plugin load time.
	 */
	private function early_init() {
		$this->migrate_legacy_options();

		$opts = $this->get_options();

		if ( empty( $opts['enabled'] ) ) {
			return;
		}

		$this->apply_error_reporting( $opts );
		$this->apply_display_settings( $opts );
		$this->apply_log_settings( $opts );
	}

	/**
	 * Re-applies error control settings after all plugins have loaded.
	 */
	public function plugins_loaded() {
		add_action( 'parse_request', array( $this, 'on_request_context_ready' ), 20, 0 );
		add_action( 'rest_api_init', array( $this, 'on_request_context_ready' ), 0, 0 );

		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			GDC_Log_Viewer::register_ajax_hooks();
			GDC_Cron_Viewer::register_ajax_hooks();
			GDC_Transient_Viewer::register_ajax_hooks();
			GDC_Http_Log::register_ajax_hooks();
			GDC_Cron_Log::register_ajax_hooks();
		}

		$opts = $this->get_options();

		if ( empty( $opts['enabled'] ) ) {
			return;
		}

		$this->apply_error_reporting( $opts );
		$this->apply_display_settings( $opts );
		$this->apply_log_settings( $opts );

		// The mu-plugin dropin registers its own shutdown handler; avoid writing
		// the same fatal record twice when both are active.
		if ( ! $this->is_mu_dropin_installed() ) {
			register_shutdown_function( array( $this, 'capture_fatal_error' ) );
		}

		// Email alerts run even when the mu-plugin dropin owns the fatal record.
		if ( GDC_Fatal_Mailer::is_enabled() ) {
			register_shutdown_function( array( $this, 'capture_fatal_email' ) );
		}
	}

	/**
	 * Records the last fatal PHP error at shutdown for display in the log viewer.
	 *
	 * @param array{type?: int, message?: string, file?: string, line?: int}|null $last_error Optional payload (defaults to error_get_last()).
	 */
	public function capture_fatal_error( ?array $last_error = null ): void {
		if ( null === $last_error ) {
			$last_error = error_get_last();
		}

		if ( ! is_array( $last_error ) || empty( $last_error['type'] ) || empty( $last_error['message'] ) ) {
			return;
		}

		$fatal_types = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

		if ( ! in_array( (int) $last_error['type'], $fatal_types, true ) ) {
			return;
		}

		$record = array(
			'ts'      => time(),
			'message' => (string) $last_error['message'],
			'file'    => isset( $last_error['file'] ) ? (string) $last_error['file'] : '',
			'line'    => isset( $last_error['line'] ) ? (int) $last_error['line'] : 0,
		);

		update_option( 'gdc_last_fatal', $record, false );
		$this->record_fatal_history( $record );
		GDC_Fatal_Mailer::maybe_send( $record );
	}

	/**
	 * Sends a fatal email from a separate shutdown hook.
	 *
	 * Registered even when the mu-plugin dropin records the fatal itself. The
	 * mailer deduplicates identical records, so running alongside
	 * capture_fatal_error() never sends the same alert twice.
	 */
	public function capture_fatal_email(): void {
		$last_error = error_get_last();

		if ( ! is_array( $last_error ) || empty( $last_error['type'] ) || empty( $last_error['message'] ) ) {
			return;
		}

		$fatal_types = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

		if ( ! in_array( (int) $last_error['type'], $fatal_types, true ) ) {
			return;
		}

		GDC_Fatal_Mailer::maybe_send(
			array(
				'ts'      => time(),
				'message' => (string) $last_error['message'],
				'file'    => isset( $last_error['file'] ) ? (string) $last_error['file'] : '',
				'line'    => isset( $last_error['line'] ) ? (int) $last_error['line'] : 0,
			)
		);
	}

	/**
	 * Prepends a fatal error to the history ring buffer and applies retention.
	 *
	 * @param array<string, mixed> $record Fatal record.
	 */
	private function record_fatal_history( array $record ): void {
		$history = get_option( 'gdc_fatal_history', array() );

		if ( ! is_array( $history ) ) {
			$history = array();
		}

		array_unshift( $history, $record );

		$days = (int) ( $this->get_options()['fatal_history_days'] ?? 30 );

		if ( $days > 0 ) {
			$cutoff  = time() - $days * DAY_IN_SECONDS;
			$history = array_values(
				array_filter(
					$history,
					static function ( $row ) use ( $cutoff ): bool {
						return is_array( $row ) && (int) ( $row['ts'] ?? 0 ) >= $cutoff;
					}
				)
			);
		}

		update_option( 'gdc_fatal_history', array_slice( $history, 0, 50 ), false );
	}

	/**
	 * Copies a fatal recorded by the mu-plugin dropin into the history.
	 *
	 * The dropin runs before regular plugins, so it cannot use this class. Its
	 * record is merged on the next admin request; the timestamp and message
	 * comparison prevents duplicate rows.
	 */
	public function maybe_sync_fatal_history(): void {
		$last = get_option( 'gdc_last_fatal', null );

		if ( ! is_array( $last ) || empty( $last['message'] ) ) {
			return;
		}

		$history = get_option( 'gdc_fatal_history', array() );
		$first   = is_array( $history ) && ! empty( $history ) ? $history[0] : array();

		$same = is_array( $first )
			&& (int) ( $first['ts'] ?? 0 ) === (int) ( $last['ts'] ?? 0 )
			&& (string) ( $first['message'] ?? '' ) === (string) $last['message']
			&& (string) ( $first['file'] ?? '' ) === (string) ( $last['file'] ?? '' )
			&& (int) ( $first['line'] ?? 0 ) === (int) ( $last['line'] ?? 0 );

		if ( $same ) {
			return;
		}

		$this->record_fatal_history( $last );
	}

	/**
	 * Re-applies error reporting once the WP environment is fully loaded.
	 *
	 * Also installs a custom error handler to suppress error types set in options.
	 */
	public function on_wp_loaded() {
		$opts = $this->get_options();

		if ( empty( $opts['enabled'] ) ) {
			return;
		}

		// Re-apply in case other plugins/themes overrode error_reporting.
		$this->apply_error_reporting( $opts );
		$this->install_error_handler( $opts );
	}

	/**
	 * Re-applies display and log settings once the request context is known.
	 *
	 * REST_REQUEST is defined on parse_request, which runs after wp_loaded, so
	 * API-context detection has to be repeated here.
	 */
	public function on_request_context_ready(): void {
		$opts = $this->get_options();

		if ( empty( $opts['enabled'] ) ) {
			return;
		}

		$this->apply_display_settings( $opts );
		$this->apply_log_settings( $opts );
	}

	// -------------------------------------------------------------------------
	// Options
	// -------------------------------------------------------------------------

	/**
	 * Returns the default option values.
	 *
	 * @return array<string, mixed>
	 */
	private function defaults(): array {
		return GDC_Options_Schema::defaults();
	}

	/**
	 * Returns the merged and sanitised plugin options.
	 *
	 * @param bool $force_refresh When true, bypasses the in-memory static cache.
	 * @return array<string, mixed>
	 */
	public function get_options( bool $force_refresh = false ): array {
		static $cached_options = null;

		if ( null !== $cached_options && ! $force_refresh ) {
			return $cached_options;
		}

		$saved = get_option( self::OPT, null );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$opts = wp_parse_args( $saved, $this->defaults() );

		foreach ( $this->bool_option_keys() as $key ) {
			$opts[ $key ] = (int) ! empty( $opts[ $key ] );
		}

		$allowed_modes = array( 'inherit', 'on', 'off' );
		if ( ! in_array( $opts['display_errors_mode'], $allowed_modes, true ) ) {
			$opts['display_errors_mode'] = 'inherit';
		}

		$opts['log_max_size_mb'] = max( 1, min( 100, (int) $opts['log_max_size_mb'] ) );
		$opts['log_path']        = trim( $opts['log_path'] );

		$cached_options = $opts;
		return $opts;
	}

	/**
	 * Copies options from the legacy 'gdc_options' key into the current key.
	 *
	 * Runs once during bootstrap instead of inside get_options(), so reading
	 * options stays free of database writes.
	 */
	public function migrate_legacy_options(): void {
		if ( null !== get_option( self::OPT, null ) ) {
			return;
		}

		$legacy = get_option( 'gdc_options', null );

		if ( ! is_array( $legacy ) ) {
			return;
		}

		update_option( self::OPT, $legacy );
		delete_option( 'gdc_options' );
	}

	/**
	 * Returns the option keys that are stored as booleans.
	 *
	 * @return string[]
	 */
	private function bool_option_keys(): array {
		return GDC_Options_Schema::bool_keys();
	}

	/**
	 * Applies a partial options patch, sanitises it and re-applies runtime settings.
	 *
	 * Unknown keys are ignored. Boolean values are interpreted as real booleans,
	 * so passing false actually disables an option (unlike a raw form submission).
	 *
	 * @param array<string, mixed> $patch Option values to change.
	 * @return array<string, mixed> Fresh, sanitised options.
	 */
	public function update_options( array $patch ): array {
		$merged = array_merge( $this->get_options( true ), $patch );
		$form   = $merged;

		foreach ( $this->bool_option_keys() as $key ) {
			if ( empty( $merged[ $key ] ) ) {
				unset( $form[ $key ] );
			} else {
				$form[ $key ] = '1';
			}
		}

		$clean = $this->sanitize_options_array( $form, false );

		update_option( self::OPT, $clean, false );

		// Refresh the static cache so side effects see the values that were
		// just saved.
		$this->get_options( true );

		if ( ! empty( $clean['enabled'] ) ) {
			$this->apply_error_reporting( $clean );
			$this->apply_display_settings( $clean );
			$this->apply_log_settings( $clean );
		}

		$this->maybe_upgrade_mu_dropin();

		return $this->get_options( true );
	}

	/**
	 * Restores every plugin option to its default value.
	 *
	 * The master switch is preserved: resetting settings must not silently
	 * re-enable error filtering on a site where the plugin was turned off.
	 * Also disables HTTP capture, which lives in its own option.
	 *
	 * @return array<string, mixed> Fresh, sanitised options.
	 */
	public function reset_options(): array {
		if ( class_exists( 'GDC_Http_Log' ) ) {
			GDC_Http_Log::set_capturing( false );
		}

		if ( class_exists( 'GDC_Cron_Log' ) ) {
			GDC_Cron_Log::set_capturing( false );
		}

		$current  = $this->get_options( true );
		$defaults = $this->defaults();

		$defaults['enabled'] = $current['enabled'];

		return $this->update_options( $defaults );
	}

	/**
	 * Returns the effective PHP and WordPress debug state for diagnostics.
	 *
	 * @return array<string, mixed>
	 */
	public function get_runtime_state(): array {
		$opts     = $this->get_options();
		$log_path = $this->resolve_log_path( $opts );
		$exists   = '' !== $log_path && file_exists( $log_path );

		return array(
			'php_version'         => PHP_VERSION,
			'wp_debug'            => defined( 'WP_DEBUG' ) ? (bool) WP_DEBUG : null,
			'wp_debug_log'        => defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : null,
			'wp_debug_display'    => defined( 'WP_DEBUG_DISPLAY' ) ? WP_DEBUG_DISPLAY : null,
			'script_debug'        => defined( 'SCRIPT_DEBUG' ) ? (bool) SCRIPT_DEBUG : null,
			'savequeries'         => defined( 'SAVEQUERIES' ) ? (bool) SAVEQUERIES : null,
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,PluginCheck.CodeAnalysis.PHPErrorReporting.DirectErrorReportingCall -- Read-only diagnostic value.
			'error_reporting'     => error_reporting(),
			'suppress_mask'       => $this->build_suppress_mask( $opts ),
			'display_errors'      => ini_get( 'display_errors' ),
			'log_errors'          => ini_get( 'log_errors' ),
			'error_log'           => ini_get( 'error_log' ),
			'log_path'            => $log_path,
			'log_exists'          => $exists,
			'log_size'            => $exists ? (int) @filesize( $log_path ) : 0,
			'log_mtime'           => $exists ? (int) @filemtime( $log_path ) : 0,
			'mu_dropin_installed' => $this->is_mu_dropin_installed(),
			'api_context'         => $this->is_api_context(),
		);
	}

	// -------------------------------------------------------------------------
	// Error reporting
	// -------------------------------------------------------------------------

	/**
	 * Builds the bitmask of error types to suppress.
	 *
	 * @param array<string, mixed> $opts Plugin options.
	 * @return int Bitmask of suppressed PHP error constants.
	 */
	private function build_suppress_mask( array $opts ): int {
		$mask = 0;

		if ( $opts['suppress_deprecated'] ) {
			$mask |= E_DEPRECATED | E_USER_DEPRECATED;
		}

		if ( $opts['suppress_notices'] ) {
			$mask |= E_NOTICE | E_USER_NOTICE;
		}

		if ( $opts['suppress_warnings'] ) {
			$mask |= E_WARNING | E_USER_WARNING;
		}

		if ( $opts['suppress_strict'] && version_compare( PHP_VERSION, '8.0.0', '<' ) && defined( 'E_STRICT' ) ) {
			$mask |= E_STRICT;
		}

		return $mask;
	}

	/**
	 * Calls error_reporting() with the calculated suppress mask applied.
	 *
	 * @param array<string, mixed> $opts Plugin options.
	 */
	private function apply_error_reporting( array $opts ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,PluginCheck.CodeAnalysis.PHPErrorReporting.DirectErrorReportingCall -- Core debug control functionality.
		error_reporting( E_ALL & ~$this->build_suppress_mask( $opts ) );
	}

	/**
	 * Installs a custom error handler that silently swallows suppressed error types.
	 *
	 * The mask is resolved on every call instead of being captured by value, so
	 * options changed later in the same request (AJAX, REST, WP-CLI) take effect
	 * without installing a second handler.
	 *
	 * @param array<string, mixed> $opts Plugin options (unused; the handler reads live options).
	 */
	private function install_error_handler( array $opts ) {
		unset( $opts );

		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		$previous = null;

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Core debug control functionality.
		$previous = set_error_handler(
			function ( $errno, $errstr, $errfile, $errline ) use ( &$previous ) {
				$suppress_mask = $this->current_suppress_mask();

				if ( 0 !== $suppress_mask && ( $errno & $suppress_mask ) ) {
					return true;
				}

				if ( is_callable( $previous ) ) {
					return call_user_func( $previous, $errno, $errstr, $errfile, $errline );
				}

				return false;
			}
		);
	}

	/**
	 * Returns the suppress mask for the options in effect right now.
	 *
	 * @return int Bitmask of suppressed PHP error constants.
	 */
	private function current_suppress_mask(): int {
		$opts = $this->get_options();

		if ( empty( $opts['enabled'] ) ) {
			return 0;
		}

		return $this->build_suppress_mask( $opts );
	}

	// -------------------------------------------------------------------------
	// Display & log settings
	// -------------------------------------------------------------------------

	/**
	 * Sets display_errors and display_startup_errors via ini_set.
	 *
	 * @param array<string, mixed> $opts Plugin options.
	 */
	private function apply_display_settings( array $opts ) {
		$is_api_context = $this->is_api_context();

		$display = '0';

		if ( $is_api_context && empty( $opts['force_in_api_contexts'] ) ) {
			$display = '0';
		} elseif ( 'on' === $opts['display_errors_mode'] ) {
				$display = '1';
		} elseif ( 'off' === $opts['display_errors_mode'] ) {
			$display = '0';
		} else {
			$display = ( defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY ) ? '1' : '0';
		}

		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged,PluginCheck.CodeAnalysis.PHPErrorReporting.IniDirectiveDisplay_errors -- Required for debug display control.
		ini_set( 'display_errors', $display );
		// Note: display_startup_errors is intentionally not set here - it only
		// affects errors emitted before script start, so ini_set() at runtime
		// would have no effect.
	}

	/**
	 * Configures log_errors and error_log ini settings.
	 *
	 * Logging is only configured when WP_DEBUG is on, matching
	 * GDC_Log_Viewer::get_debug_state() and the admin UI. Otherwise the plugin
	 * would redirect direct error_log() calls even though PHP reports nothing.
	 *
	 * @param array<string, mixed> $opts     Plugin options.
	 * @param bool|null            $wp_debug Optional WP_DEBUG override (tests).
	 */
	private function apply_log_settings( array $opts, ?bool $wp_debug = null ) {
		$wp_debug = null === $wp_debug ? ( defined( 'WP_DEBUG' ) && WP_DEBUG ) : $wp_debug;

		if ( ! $wp_debug ) {
			return;
		}

		if ( empty( $opts['log_enabled'] ) ) {
			ini_set( 'log_errors', '0' ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Required for log control.
			// Direct error_log() calls ignore log_errors and still append to the
			// configured file, so point the log sink at the OS null device too.
			ini_set( 'error_log', $this->get_null_device() ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Required for log control.
			return;
		}

		$log_path = $this->resolve_log_path( $opts );

		if ( empty( $log_path ) ) {
			$log_path = WP_CONTENT_DIR . '/debug.log';
		}

		$this->rotate_log_if_needed( $log_path, $opts['log_max_size_mb'] );

		if ( $this->ensure_log_writable( $log_path ) ) {
			ini_set( 'log_errors', '1' ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Required for log control.
			ini_set( 'error_log', $log_path ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Required for log control.
		}
	}

	// -------------------------------------------------------------------------
	// Log path helpers
	// -------------------------------------------------------------------------

	/**
	 * Returns the OS null device path used to discard logged output.
	 *
	 * @return string "NUL" on Windows, "/dev/null" elsewhere.
	 */
	private function get_null_device(): string {
		return 'Windows' === PHP_OS_FAMILY ? 'NUL' : '/dev/null';
	}

	/**
	 * Determines the active log file path from options or WordPress constants.
	 *
	 * @param array<string, mixed> $opts Plugin options.
	 * @return string Absolute path to the log file, or empty string if not configured.
	 */
	public function resolve_log_path( array $opts ): string {
		if ( ! empty( $opts['log_path'] ) ) {
			$path = $opts['log_path'];

			if ( ! $this->is_absolute_path( $path ) ) {
				$path = WP_CONTENT_DIR . '/' . ltrim( $path, '/' );
			}

			return $this->sanitize_option_path( $path );
		}

		if ( defined( 'WP_DEBUG_LOG' ) ) {
			if ( true === WP_DEBUG_LOG || 1 === WP_DEBUG_LOG ) {
				return WP_CONTENT_DIR . '/debug.log';
			}

			if ( is_string( WP_DEBUG_LOG ) && '' !== WP_DEBUG_LOG ) {
				$path = WP_DEBUG_LOG;

				if ( ! $this->is_absolute_path( $path ) ) {
					$path = WP_CONTENT_DIR . '/' . ltrim( $path, '/' );
				}

				return $this->sanitize_path( $path );
			}
		}

		return '';
	}

	/**
	 * Returns true when the given path is absolute on Unix or Windows.
	 *
	 * @param string $path Path to test.
	 * @return bool
	 */
	private function is_absolute_path( string $path ): bool {
		return ( isset( $path[0] ) && '/' === $path[0] ) || preg_match( '/^[a-zA-Z]:[\\\\\/]/', $path );
	}

	/**
	 * Normalises a filesystem path by removing null bytes and standardising slashes.
	 *
	 * Returns an empty string when the path contains a parent-traversal ("..")
	 * component, preventing the log file from being pointed at critical files
	 * such as wp-config.php.
	 *
	 * @param string $path Raw path.
	 * @return string Sanitised path, or '' when the path is unsafe.
	 */
	private function sanitize_path( string $path ): string {
		$path = str_replace( array( "\0", "\r", "\n" ), '', $path );
		$path = str_replace( '\\', '/', $path );
		$path = preg_replace( '#/+#', '/', $path );

		foreach ( explode( '/', $path ) as $part ) {
			if ( '..' === $part ) {
				return '';
			}
		}

		return $path;
	}

	/**
	 * Validates and normalises a log path from the options form.
	 *
	 * Relative paths are stored as-is but validated as if they were resolved
	 * below WP_CONTENT_DIR, so the same allowlist applies to both forms.
	 *
	 * @param string $path Raw option value.
	 * @return string Stored path, or '' when unsafe.
	 */
	private function sanitize_option_log_path( string $path ): string {
		$path = trim( $path );

		if ( '' === $path ) {
			return '';
		}

		$normalized = $this->sanitize_path( $path );

		if ( '' === $normalized || ! preg_match( '/\.log$/i', $normalized ) ) {
			return '';
		}

		if ( ! $this->is_absolute_path( $normalized ) ) {
			$absolute = WP_CONTENT_DIR . '/' . ltrim( $normalized, '/' );

			return '' === $this->sanitize_option_path( $absolute ) ? '' : ltrim( $normalized, '/' );
		}

		return $this->sanitize_option_path( $normalized );
	}

	/**
	 * Validates a log path coming from plugin options.
	 *
	 * Option paths must stay inside WP_CONTENT_DIR and use a .log extension;
	 * otherwise an administrator could point Clear/Download at arbitrary files
	 * such as wp-config.php.
	 *
	 * @param string $path Absolute, normalised path.
	 * @return string Sanitised path, or '' when the path is unsafe.
	 */
	private function sanitize_option_path( string $path ): string {
		$path = $this->sanitize_path( $path );

		if ( '' === $path ) {
			return '';
		}

		if ( ! preg_match( '/\.log$/i', $path ) ) {
			return '';
		}

		$content_dir = rtrim( str_replace( '\\', '/', WP_CONTENT_DIR ), '/' );

		if ( 'Windows' === PHP_OS_FAMILY ) {
			$inside = 0 === strpos( strtolower( $path ), strtolower( $content_dir . '/' ) );
		} else {
			$inside = 0 === strpos( $path, $content_dir . '/' );
		}

		return $inside ? $path : '';
	}

	/**
	 * Ensures the log file and its parent directory exist and are writable.
	 *
	 * @param string $log_path Absolute path to the log file.
	 * @return bool True when the log file is ready for writing.
	 */
	private function ensure_log_writable( string $log_path ): bool {
		$dir = dirname( $log_path );

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Low-level check before WP_Filesystem is available.
		if ( ! is_writable( $dir ) ) {
			return false;
		}

		if ( ! file_exists( $log_path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Low-level log file creation before WP_Filesystem is available.
			$handle = @fopen( $log_path, 'a' );
			if ( false === $handle ) {
				return false;
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			@chmod( $log_path, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- Low-level check before WP_Filesystem is available.
		return is_writable( $log_path );
	}

	/**
	 * Renames the log file with a date suffix when it exceeds the size limit.
	 *
	 * @param string $log_path    Absolute path to the log file.
	 * @param int    $max_size_mb Maximum allowed size in megabytes.
	 */
	private function rotate_log_if_needed( string $log_path, int $max_size_mb ) {
		if ( ! file_exists( $log_path ) ) {
			return;
		}

		$size_bytes = @filesize( $log_path );

		if ( false === $size_bytes ) {
			return;
		}

		$max_bytes = $max_size_mb * 1024 * 1024;

		if ( $size_bytes > $max_bytes ) {
			$backup = $log_path . '.' . gmdate( 'Y-m-d_H-i-s' ) . '.old';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Low-level log rotation before WP_Filesystem is available.
			@rename( $log_path, $backup );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch
			@touch( $log_path );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			@chmod( $log_path, 0644 );
		}
	}

	// -------------------------------------------------------------------------
	// API context detection
	// -------------------------------------------------------------------------

	/**
	 * Returns true when the current request is an automated or API context.
	 *
	 * Includes AJAX, REST API, XML-RPC, WP-Cron, WP-CLI, and heartbeat.
	 *
	 * @return bool
	 */
	private function is_api_context(): bool {
		if ( ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			( defined( 'MS_FILES_REQUEST' ) && MS_FILES_REQUEST ) ||
			( defined( 'WP_INSTALLING' ) && WP_INSTALLING ) ||
			( defined( 'DOING_CRON' ) && DOING_CRON ) ||
			( defined( 'WP_CLI' ) && WP_CLI ) ||
			( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) ||
			( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) ||
		     // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read-only context detection, not form processing.
			( isset( $_POST['action'] ) && is_string( $_POST['action'] ) && 'heartbeat' === sanitize_text_field( wp_unslash( $_POST['action'] ) ) ) ) {
			return true;
		}

		return false;
	}
}

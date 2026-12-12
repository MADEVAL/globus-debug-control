<?php
/**
 * GLOBUS Debug Control - Log Viewer
 *
 * Displays, paginates, clears, and serves the WordPress debug log.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders and manages the WordPress debug log viewer.
 *
 * @package GlobusDebugControl
 */
final class GDC_Log_Viewer {

	private const LINES_PER_PAGE = 200;
	private const NONCE_ACTION   = 'gdc_log_viewer';
	private const NONCE_CLEAR    = 'gdc_log_clear';
	private const NONCE_FATAL    = 'gdc_fatal_clear';
	public const NONCE_GENERATE  = 'gdc_generate_error';

	/**
	 * Admin bar clear action.
	 */
	private const AB_CLEAR_VAR   = 'gdc_clear_log_ab';
	private const AB_CLEAR_NONCE = 'gdc_log_clear_ab';

	/**
	 * CSV export.
	 */
	private const CSV_VAR   = 'log_csv';
	private const CSV_NONCE = 'gdc_log_csv';

	/**
	 * Query argument names used by the log filter form.
	 */
	private const QUERY_VAR    = 'logq';
	private const SEVERITY_VAR = 'logsev';
	private const FROM_VAR     = 'logfrom';
	private const TO_VAR       = 'logto';
	private const GROUP_VAR    = 'loggroup';

	/**
	 * Maximum number of search hits highlighted in the rendered page.
	 */
	private const MAX_HIGHLIGHTS = 500;

	/**
	 * Code context panel: nonce, radius and read limits.
	 */
	private const CONTEXT_NONCE     = 'gdc_log_context';
	private const CONTEXT_RADIUS    = 10;
	private const CONTEXT_MAX_BYTES = 2097152;

	/**
	 * File extensions the context panel is allowed to read.
	 */
	private const CONTEXT_EXTENSIONS = array( 'php', 'inc', 'phtml' );

	/**
	 * Maximum number of bytes read from the end of the log for any view.
	 *
	 * Shared by the log viewer, the Overview line counter and the severity
	 * summary so every screen reports the same window.
	 */
	public const TAIL_BYTES = 2097152;

	/**
	 * Returns the resolved absolute path to the active debug log file.
	 *
	 * @return string Absolute path to the log file.
	 */
	public static function get_log_path(): string {
		$plugin = Globus_Debug_Control::instance();
		$opts   = $plugin->get_options();
		$path   = $plugin->resolve_log_path( $opts );

		if ( empty( $path ) ) {
			$path = WP_CONTENT_DIR . '/debug.log';
		}

		return $path;
	}

	/**
	 * Handles the "Clear Log" form submission, truncates the log file, and redirects.
	 */
	public static function handle_clear_action(): void {
		if ( ! isset( $_POST['gdc_clear_log'] ) ) {
			return;
		}

		check_admin_referer( self::NONCE_CLEAR );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			return;
		}

		$path    = self::get_log_path();
		$cleared = false;

		if ( is_file( $path ) && wp_is_writable( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$cleared = false !== @file_put_contents( $path, '' );
		}

		wp_safe_redirect(
			GDC_UI::module_url(
				'log',
				$cleared ? array( 'cleared' => '1' ) : array( 'gdc_clear_error' => '1' )
			)
		);
		exit;
	}

	/**
	 * Handles the "Clear fatal history" form: forgets the last fatal banner and the history.
	 *
	 * Both options go together: maybe_sync_fatal_history() would copy a remaining
	 * gdc_last_fatal back into an emptied history on the next admin request.
	 */
	public static function handle_clear_fatal_action(): void {
		if ( ! isset( $_POST['gdc_clear_fatal'] ) ) {
			return;
		}

		check_admin_referer( self::NONCE_FATAL );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			return;
		}

		delete_option( 'gdc_last_fatal' );
		delete_option( 'gdc_fatal_history' );

		wp_safe_redirect( GDC_UI::module_url( 'log', array( 'cleared' => '1' ) ) );
		exit;
	}

	/**
	 * Returns the nonced URL used by the admin bar "Clear log" link.
	 *
	 * @return string
	 */
	public static function admin_bar_clear_url(): string {
		return wp_nonce_url(
			GDC_UI::module_url( 'log', array( self::AB_CLEAR_VAR => '1' ) ),
			self::AB_CLEAR_NONCE
		);
	}

	/**
	 * Handles the admin bar "Clear log" link.
	 *
	 * Uses a dedicated nonce and query argument so it cannot be confused with
	 * the POST form on the log screen.
	 */
	public static function handle_admin_bar_clear_action(): void {
		if ( ! isset( $_GET[ self::AB_CLEAR_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
			return;
		}

		check_admin_referer( self::AB_CLEAR_NONCE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			return;
		}

		$path    = self::get_log_path();
		$cleared = false;

		if ( is_file( $path ) && wp_is_writable( $path ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$cleared = false !== @file_put_contents( $path, '' );
		}

		wp_safe_redirect(
			GDC_UI::module_url(
				'log',
				$cleared ? array( 'cleared' => '1' ) : array( 'gdc_clear_error' => '1' )
			)
		);
		exit;
	}

	/**
	 * Returns the number of log lines added since the user last opened the log.
	 *
	 * Returns zero until the user has opened the log at least once, so a fresh
	 * install does not report the entire backlog as unread.
	 *
	 * @return int
	 */
	public static function get_new_error_count(): int {
		$path = self::get_log_path();

		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return 0;
		}

		$size = (int) @filesize( $path );
		$seen = get_user_meta( get_current_user_id(), 'gdc_log_seen_size', true );

		if ( '' === $seen ) {
			return 0;
		}

		$seen = (int) $seen;

		if ( $size <= $seen ) {
			return 0;
		}

		// Read at most 256 KB after the last seen offset; enough for the badge.
		$length = min( $size - $seen, 262144 );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Counting new log lines from the last seen offset.
		$handle = @fopen( $path, 'rb' );

		if ( false === $handle ) {
			return 0;
		}

		fseek( $handle, $seen );
		$chunk = fread( $handle, $length ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return false === $chunk ? 0 : substr_count( $chunk, "\n" );
	}

	/**
	 * Stores the current log size as the user's last seen position.
	 *
	 * @param string $path Absolute log path.
	 */
	public static function mark_log_seen( string $path ): void {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$size = is_file( $path ) ? (int) @filesize( $path ) : 0;

		update_user_meta( get_current_user_id(), 'gdc_log_seen_size', $size );
	}

	/**
	 * Returns a nonced CSV export URL for the active filters.
	 *
	 * @param array{q: string, severity: string, from: int|null, to: int|null} $filters Filters.
	 * @return string
	 */
	public static function csv_url( array $filters ): string {
		return wp_nonce_url(
			GDC_UI::module_url( 'log', array_merge( self::filter_query_args( $filters ), array( self::CSV_VAR => '1' ) ) ),
			self::CSV_NONCE
		);
	}

	/**
	 * Returns the CSV export button for the shared page header.
	 *
	 * @return string Escaped button markup, or an empty string when the log is missing or empty.
	 */
	public static function page_actions(): string {
		$path = self::get_log_path();

		if ( ! is_file( $path ) || (int) @filesize( $path ) <= 0 ) {
			return '';
		}

		return '<a class="gdc-btn gdc-btn--surface" href="' . esc_url( self::csv_url( self::get_request_filters() ) ) . '">'
			. GDC_UI::icon( 'cloud-download' )
			. esc_html__( 'Export CSV', 'globus-debug-control' )
			. '</a>';
	}

	/**
	 * Builds a CSV document from log lines.
	 *
	 * @param string[] $lines Log lines.
	 * @return string CSV data with a header row.
	 */
	public static function build_csv( array $lines ): string {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory CSV buffer.

		if ( false === $handle ) {
			return '';
		}

		fputcsv( $handle, array( 'Time (UTC)', 'Severity', 'Message', 'File', 'Line' ), ',', '"', '\\' );

		foreach ( $lines as $line ) {
			$timestamp = self::parse_log_timestamp( $line );
			$display   = self::mask_secrets( $line );
			$location  = self::extract_location( $display );

			fputcsv(
				$handle,
				array(
					null !== $timestamp ? gmdate( 'Y-m-d H:i:s', $timestamp ) : '',
					self::severity_key( $display ),
					$display,
					null !== $location ? $location['file'] : '',
					null !== $location ? (string) $location['line'] : '',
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
	 * Streams the filtered log as a CSV download.
	 */
	public static function handle_csv_action(): void {
		if ( ! isset( $_GET[ self::CSV_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below.
			return;
		}

		check_admin_referer( self::CSV_NONCE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'globus-debug-control' ) );
		}

		$filters = self::get_request_filters();
		$lines   = self::read_filtered_tail( $filters );
		$csv     = self::build_csv( $lines );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="debug-log-' . gmdate( 'Ymd-His' ) . '.csv"' );
		header( 'Content-Length: ' . strlen( $csv ) );
		header( 'Pragma: no-cache' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV export, escaped by fputcsv.
		exit;
	}

	/**
	 * Reads the tail window and applies the active filters.
	 *
	 * @param array{q: string, severity: string, from: int|null, to: int|null} $filters Filters.
	 * @return string[]
	 */
	private static function read_filtered_tail( array $filters ): array {
		$path = self::get_log_path();

		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return array();
		}

		$size = (int) @filesize( $path );

		if ( $size <= 0 ) {
			return array();
		}

		if ( $size <= self::TAIL_BYTES ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$content = @file_get_contents( $path );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Tail read for CSV export.
			$handle = @fopen( $path, 'r' );

			if ( false === $handle ) {
				return array();
			}

			fseek( $handle, -self::TAIL_BYTES, SEEK_END );
			fgets( $handle );
			$content = fread( $handle, self::TAIL_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}

		if ( false === $content ) {
			return array();
		}

		$lines = array_reverse( explode( "\n", rtrim( $content ) ) );

		return self::filter_lines(
			$lines,
			$filters['q'],
			$filters['severity'],
			$filters['from'],
			$filters['to']
		);
	}

	/**
	 * Handles the log file download request, streaming the file as a text attachment.
	 */
	public static function handle_download_action(): void {
		if ( ! isset( $_GET['gdc_dl'] ) || '1' !== $_GET['gdc_dl'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		check_admin_referer( 'gdc_log_download' );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'globus-debug-control' ) );
		}

		$path = self::get_log_path();

		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'Log file not found.', 'globus-debug-control' ) );
		}

		$filename = basename( $path );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . (int) filesize( $path ) );
		header( 'Pragma: no-cache' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streaming a local log file for download; readfile is the correct low-level API here.
		readfile( $path );
		exit;
	}

	/**
	 * Returns the list of error type keys that are currently suppressed by plugin settings.
	 *
	 * @return string[] E.g. ['notice', 'deprecated'].
	 */
	public static function get_suppressed_types(): array {
		$opts       = Globus_Debug_Control::instance()->get_options();
		$map        = array(
			'notice'     => 'suppress_notices',
			'warning'    => 'suppress_warnings',
			'deprecated' => 'suppress_deprecated',
		);
		$suppressed = array();
		foreach ( $map as $type => $opt_key ) {
			if ( ! empty( $opts[ $opt_key ] ) ) {
				$suppressed[] = $type;
			}
		}
		return $suppressed;
	}

	/**
	 * Returns the effective debug/log state used by the viewer UI.
	 *
	 * @return array{wp_debug: bool, wp_debug_log: bool|string|null, plugin_enabled: bool, log_enabled: bool, logging_active: bool, log_path: string}
	 */
	public static function get_debug_state(): array {
		$opts = Globus_Debug_Control::instance()->get_options();

		$wp_debug       = GDC_WpConfig_Debug::is_wp_debug_on();
		$wp_debug_log   = GDC_WpConfig_Debug::is_wp_debug_log_on();
		$plugin_enabled = ! empty( $opts['enabled'] );
		$log_enabled    = ! empty( $opts['log_enabled'] );

		// WordPress core writes to debug.log when WP_DEBUG_LOG is on, even with
		// the plugin disabled; the plugin only adds its own redirect when both
		// the plugin and its logging option are enabled.
		$logging_active = $wp_debug && ( ( $plugin_enabled && $log_enabled ) || $wp_debug_log );

		return array(
			'wp_debug'       => $wp_debug,
			'wp_debug_log'   => GDC_WpConfig_Debug::get_wp_debug_log_value(),
			'plugin_enabled' => $plugin_enabled,
			'log_enabled'    => $log_enabled,
			'logging_active' => $logging_active,
			'log_path'       => self::get_log_path(),
		);
	}

	/**
	 * Registers AJAX action hooks for the log viewer.
	 */
	public static function register_ajax_hooks(): void {
		add_action( 'wp_ajax_gdc_log_status', array( self::class, 'ajax_log_status' ) );
		add_action( 'wp_ajax_gdc_generate_error', array( self::class, 'ajax_generate_error' ) );
		add_action( 'wp_ajax_gdc_log_context', array( self::class, 'ajax_log_context' ) );
	}

	/**
	 * AJAX handler: returns current log file modification time and size as JSON.
	 */
	public static function ajax_log_status(): void {
		check_ajax_referer( self::NONCE_ACTION );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}
		$path  = self::get_log_path();
		$mtime = file_exists( $path ) ? (int) @filemtime( $path ) : 0;
		$size  = file_exists( $path ) ? (int) @filesize( $path ) : 0;
		wp_send_json_success(
			array(
				'mtime' => $mtime,
				'size'  => $size,
			)
		);
	}

	/**
	 * AJAX handler: triggers a test PHP error of the requested type and writes it to the log.
	 *
	 * Accepts POST param `type`: notice | warning | deprecated | error | exception | fatal | parse.
	 *
	 * @throws \RuntimeException Intentionally thrown when type is 'exception' (caught internally).
	 */
	public static function ajax_generate_error(): void {
		check_ajax_referer( self::NONCE_GENERATE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}

		if ( ! self::get_debug_state()['logging_active'] ) {
			wp_send_json_error( 'Error logging is inactive. Enable WP_DEBUG and error logging first.', 409 );
		}

		$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'notice';

		$trigger_map = array(
			'notice'     => E_USER_NOTICE,
			'warning'    => E_USER_WARNING,
			'deprecated' => E_USER_DEPRECATED,
		);

		$valid_types = array( 'notice', 'warning', 'deprecated', 'error', 'exception', 'fatal', 'parse' );

		if ( ! in_array( $type, $valid_types, true ) ) {
			wp_send_json_error( 'Invalid error type.' );
		}

		if ( in_array( $type, self::get_suppressed_types(), true ) ) {
			wp_send_json_error( 'This error type is suppressed by the current settings, so the test would not reach the log.', 409 );
		}

		$label = '[GLOBUS Debug Control] Test ' . strtoupper( $type ) . ' generated by admin.'; // Value is validated against a whitelist above.

		if ( array_key_exists( $type, $trigger_map ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_trigger_error,WordPress.Security.EscapeOutput.OutputNotEscaped -- Intentional test error for debug log verification; $label is built from a validated whitelist.
			trigger_error( $label, $trigger_map[ $type ] );
		} elseif ( 'exception' === $type ) {
			try {
				throw new \RuntimeException( $label );
			} catch ( \RuntimeException $e ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional test error for debug log verification.
				error_log( 'PHP Fatal error: Uncaught RuntimeException: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
			}
		} elseif ( 'error' === $type ) {
			// Simulated E_USER_ERROR: trigger_error( ..., E_USER_ERROR ) is fatal
			// and would kill the AJAX response before it is sent, so only write
			// the line PHP would have produced.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional test error for debug log verification.
			error_log( 'PHP Fatal error: ' . $label . ' in ' . __FILE__ . ':' . __LINE__ );
		} elseif ( 'fatal' === $type ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional test error for debug log verification.
			error_log( 'PHP Fatal error: ' . $label . ' in ' . __FILE__ . ':' . __LINE__ );
		} elseif ( 'parse' === $type ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional test error for debug log verification.
			error_log( 'PHP Parse error: ' . $label . ' in ' . __FILE__ . ':' . __LINE__ );
		}

		GDC_Overview::set_onboarding_flag( 'gdc_onboarding_test_done' );

		wp_send_json_success( array( 'type' => $type ) );
	}

	/**
	 * Extracts a PHP file location from a log line.
	 *
	 * Handles `in /path/file.php on line 42`, `in /path/file.php:42` and the
	 * shorter `/path/file.php:42` form. URLs are ignored.
	 *
	 * @param string $line Single log line text.
	 * @return array{text: string, file: string, line: int}|null Location or null.
	 */
	public static function extract_location( string $line ): ?array {
		$patterns = array(
			'/\bin\s+(?P<file>(?:[A-Za-z]:[\\\\\/]|\/)[^\s"\'<>]+?\.(?:php|inc|phtml))(?::(?P<colon_line>\d+)| on line (?P<on_line>\d+))/i',
			'/(?<![A-Za-z0-9:\/\\\\])(?P<file>(?:[A-Za-z]:[\\\\\/]|\/)[^\s"\'<>:]+?\.(?:php|inc|phtml)):(?P<path_line>\d+)/i',
		);

		foreach ( $patterns as $pattern ) {
			if ( ! preg_match( $pattern, $line, $matches ) ) {
				continue;
			}

			$line_number = 0;

			foreach ( array( 'colon_line', 'on_line', 'path_line' ) as $group ) {
				if ( ! empty( $matches[ $group ] ) ) {
					$line_number = (int) $matches[ $group ];
					break;
				}
			}

			if ( $line_number < 1 || empty( $matches['file'] ) ) {
				continue;
			}

			$text = (string) $matches['file'];

			// Keep the visible highlight matching what the reader sees.
			if ( ! empty( $matches['path_line'] ) ) {
				$text .= ':' . $line_number;
			}

			return array(
				'text' => $text,
				'file' => (string) $matches['file'],
				'line' => $line_number,
			);
		}

		return null;
	}

	/**
	 * Returns true when a file may be read by the context panel.
	 *
	 * Only readable source files inside ABSPATH or WP_CONTENT_DIR qualify. The
	 * realpath check resolves `..`, symlinks and Windows short names first.
	 *
	 * @param string $path Absolute or relative file path from a log line.
	 * @return bool
	 */
	public static function is_allowed_context_path( string $path ): bool {
		$real = realpath( $path );

		if ( false === $real || ! is_file( $real ) || ! is_readable( $real ) ) {
			return false;
		}

		$extension = strtolower( (string) pathinfo( $real, PATHINFO_EXTENSION ) );

		if ( ! in_array( $extension, self::CONTEXT_EXTENSIONS, true ) ) {
			return false;
		}

		$normalize = static function ( string $value ): string {
			$value = str_replace( '\\', '/', $value );

			return DIRECTORY_SEPARATOR === '\\' ? strtolower( $value ) : $value;
		};

		$target = $normalize( $real ) . '/';
		$roots  = array( ABSPATH, WP_CONTENT_DIR );

		foreach ( $roots as $root ) {
			$real_root = realpath( $root );

			if ( false === $real_root ) {
				continue;
			}

			$prefix = $normalize( $real_root ) . '/';

			if ( 0 === strpos( $target, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Returns the source lines around a location.
	 *
	 * @param string $file Absolute path from the log line.
	 * @param int    $line Target line, 1-based.
	 * @return array<string, mixed>|\WP_Error Context payload or an error.
	 */
	public static function read_context( string $file, int $line ) {
		if ( $line < 1 ) {
			return new \WP_Error( 'gdc_context_invalid_line', __( 'Invalid line number.', 'globus-debug-control' ) );
		}

		if ( ! self::is_allowed_context_path( $file ) ) {
			return new \WP_Error( 'gdc_context_forbidden', __( 'This file is outside the allowed WordPress directories.', 'globus-debug-control' ), array( 'status' => 403 ) );
		}

		$size = @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Unreadable files are reported below.

		if ( false !== $size && $size > self::CONTEXT_MAX_BYTES ) {
			return new \WP_Error( 'gdc_context_too_large', __( 'The file is too large to show a context window.', 'globus-debug-control' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file -- Reading a local source file for the admin context panel.
		$source = @file( $file, FILE_IGNORE_NEW_LINES );

		if ( false === $source ) {
			return new \WP_Error( 'gdc_context_unreadable', __( 'The file could not be read.', 'globus-debug-control' ) );
		}

		$count = count( $source );

		if ( $line > $count ) {
			return new \WP_Error( 'gdc_context_out_of_range', __( 'The requested line is outside the file.', 'globus-debug-control' ) );
		}

		$start = max( 1, $line - self::CONTEXT_RADIUS );
		$end   = min( $count, $line + self::CONTEXT_RADIUS );
		$lines = array();
		for ( $number = $start; $number <= $end; $number++ ) {
			$lines[] = array(
				'n'       => $number,
				'text'    => (string) $source[ $number - 1 ],
				'current' => $number === $line,
			);
		}

		return array(
			'file'  => $file,
			'line'  => $line,
			'start' => $start,
			'end'   => $end,
			'total' => $count,
			'lines' => $lines,
		);
	}

	/**
	 * AJAX handler: returns the source context around a log file location.
	 */
	public static function ajax_log_context(): void {
		check_ajax_referer( self::CONTEXT_NONCE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'globus-debug-control' ) ), 403 );
		}

		$file = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';
		$line = isset( $_POST['line'] ) ? (int) $_POST['line'] : 0;

		if ( '' === $file ) {
			wp_send_json_error( array( 'message' => __( 'No file was provided.', 'globus-debug-control' ) ), 400 );
		}

		$context = self::read_context( $file, $line );

		if ( is_wp_error( $context ) ) {
			$error_data = $context->get_error_data();
			$status     = is_array( $error_data ) && isset( $error_data['status'] ) ? (int) $error_data['status'] : 400;
			wp_send_json_error( array( 'message' => $context->get_error_message() ), $status );
		}

		wp_send_json_success( $context );
	}

	/**
	 * Renders the full log viewer UI with pagination, toolbar, and line list.
	 */
	public static function render(): void {
		$path         = self::get_log_path();
		$debug_state  = self::get_debug_state();
		$can_generate = $debug_state['logging_active'];
		$page         = max( 1, isset( $_GET['logpage'] ) ? (int) $_GET['logpage'] : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.

		$exists = file_exists( $path );
		$size   = $exists ? @filesize( $path ) : 0;
		$mtime  = $exists ? (int) @filemtime( $path ) : 0;

		self::mark_log_seen( $path );

		if ( ! get_option( 'gdc_onboarding_log_viewed', false ) ) {
			GDC_Overview::set_onboarding_flag( 'gdc_onboarding_log_viewed' );
		}

		$lines      = array();
		$total      = 0;
		$filters    = self::get_request_filters();
		$grouped    = isset( $_GET[ self::GROUP_VAR ] ) && '1' === sanitize_key( wp_unslash( $_GET[ self::GROUP_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view toggle.
		$group_meta = array();

		$refresh_interval = (int) Globus_Debug_Control::instance()->get_options()['log_refresh_interval'];

		if ( ! in_array( $refresh_interval, array( 0, 3, 5, 10 ), true ) ) {
			$refresh_interval = 5;
		}

		/** Maximum bytes to read for log rendering (shared with the Overview). */
		$max_render_bytes = self::TAIL_BYTES;

		if ( $exists && $size > 0 ) {
			if ( $size <= $max_render_bytes ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$content = @file_get_contents( $path );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Low-level tail read for large log files.
				$handle = @fopen( $path, 'r' );
				if ( false !== $handle ) {
					fseek( $handle, -$max_render_bytes, SEEK_END );
					fgets( $handle ); // Discard partial first line.
					$content = fread( $handle, $max_render_bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
					fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				} else {
					$content = false;
				}
			}

			$all = false !== $content ? array_reverse( explode( "\n", rtrim( $content ) ) ) : array();

			// Total before filtering, used by the "N of M" summary.
			$total_all = count( $all );
			$filtered  = self::filter_lines(
				$all,
				$filters['q'],
				$filters['severity'],
				$filters['from'],
				$filters['to']
			);

			$total_lines = count( $filtered );

			if ( $grouped ) {
				$groups      = self::group_lines( $filtered );
				$total       = count( $groups );
				$total_pages = $total > 0 ? (int) ceil( $total / self::LINES_PER_PAGE ) : 1;
				$page        = min( $page, $total_pages );
				$offset      = ( $page - 1 ) * self::LINES_PER_PAGE;
				$page_groups = array_slice( $groups, $offset, self::LINES_PER_PAGE );

				foreach ( $page_groups as $index => $group ) {
					$lines[]              = $group['line'];
					$group_meta[ $index ] = $group;
				}
			} else {
				$total       = $total_lines;
				$total_pages = $total > 0 ? (int) ceil( $total / self::LINES_PER_PAGE ) : 1;
				$page        = min( $page, $total_pages );
				$offset      = ( $page - 1 ) * self::LINES_PER_PAGE;
				$lines       = array_slice( $filtered, $offset, self::LINES_PER_PAGE );
			}
		}

		$total_all   = isset( $total_all ) ? (int) $total_all : 0;
		$total_lines = isset( $total_lines ) ? (int) $total_lines : 0;
		$total_pages = isset( $total_pages ) ? (int) $total_pages : 1;
		$has_filters = self::filters_active( $filters );
		$filter_args = self::filter_query_args( $filters, $grouped );
		$from_value  = null !== $filters['from'] ? gmdate( 'Y-m-d', $filters['from'] ) : '';
		$to_value    = null !== $filters['to'] ? gmdate( 'Y-m-d', $filters['to'] ) : '';

		$error_type_options = array(
			'notice'     => 'E_USER_NOTICE',
			'warning'    => 'E_USER_WARNING',
			'deprecated' => 'E_USER_DEPRECATED',
			'error'      => 'E_USER_ERROR (sim.)',
			'exception'  => 'Uncaught Exception',
			'fatal'      => 'Fatal Error (sim.)',
			'parse'      => 'Parse Error (sim.)',
		);
		$suppressed_types   = self::get_suppressed_types();
		?>
		<div class="gdc-log-viewer">

			<div class="gdc-dependency gdc-mb-3h"><?php GDC_WpConfig_Debug::render_dependency_notice( 'log' ); ?></div>

			<script>var gdcLog=
			<?php
			echo wp_json_encode(
				array(
					'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
					'nonce'           => wp_create_nonce( self::NONCE_GENERATE ),
					'statusNonce'     => wp_create_nonce( self::NONCE_ACTION ),
					'mtime'           => $mtime,
					'refreshInterval' => $refresh_interval,
					'suppressedTypes' => $suppressed_types,
					'query'           => $filters['q'],
					'maxHighlights'   => self::MAX_HIGHLIGHTS,
					'contextNonce'    => wp_create_nonce( self::CONTEXT_NONCE ),
					'contextLabels'   => array(
						'loading' => __( 'Loading code context...', 'globus-debug-control' ),
						'error'   => __( 'Could not load the file context.', 'globus-debug-control' ),
					),
					'groupLabels'     => array(
						'firstSeen' => __( 'First seen', 'globus-debug-control' ),
						'lastSeen'  => __( 'Last seen', 'globus-debug-control' ),
					),
				)
			);
			?>
							;</script>

			<div class="gdc-card gdc-mb-3h gdc-workbench gdc-log-workbench">
				<div class="gdc-workbench-head">
					<div class="gdc-workbench-meta">
						<?php if ( $exists ) : ?>
							<code title="<?php echo esc_attr( $path ); ?>"><?php echo esc_html( $path ); ?></code>
							<button type="button" class="gdc-btn gdc-btn--icon" data-gdc-copy="<?php echo esc_attr( $path ); ?>" aria-label="<?php esc_attr_e( 'Copy log path', 'globus-debug-control' ); ?>" title="<?php esc_attr_e( 'Copy log path', 'globus-debug-control' ); ?>">
								<?php echo GDC_UI::icon( 'copy', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							</button>
							<span class="gdc-chip"><?php echo esc_html( size_format( (int) $size ) ); ?></span>
							<span class="gdc-chip" data-gdc-log-match="<?php echo esc_attr( (string) $total ); ?>" data-gdc-log-total="<?php echo esc_attr( (string) $total_all ); ?>" data-gdc-log-lines="<?php echo esc_attr( (string) $total_lines ); ?>" data-gdc-log-grouped="<?php echo $grouped ? '1' : '0'; ?>">
								<?php
								if ( $grouped ) {
									echo esc_html(
										sprintf(
											/* translators: 1: number of groups, 2: number of matching log lines */
											_n( '%1$s group from %2$s lines', '%1$s groups from %2$s lines', $total, 'globus-debug-control' ),
											number_format_i18n( $total ),
											number_format_i18n( $total_lines )
										)
									);
								} elseif ( $has_filters ) {
									echo esc_html(
										sprintf(
											/* translators: 1: matching log lines, 2: all log lines in the tail window */
											__( '%1$s of %2$s lines', 'globus-debug-control' ),
											number_format_i18n( $total ),
											number_format_i18n( $total_all )
										)
									);
								} else {
									echo esc_html(
										sprintf(
											/* translators: %s: number of log lines */
											_n( '%s line', '%s lines', $total, 'globus-debug-control' ),
											number_format_i18n( $total )
										)
									);
								}
								?>
							</span>
						<?php else : ?>
							<span><?php esc_html_e( 'Log file does not exist.', 'globus-debug-control' ); ?></span>
						<?php endif; ?>
					</div>

					<div class="gdc-workbench-actions">
						<?php if ( $exists && $size > 0 ) : ?>
							<label class="gdc-check gdc-log-wrap-label">
								<input type="checkbox" id="gdc-log-wrap-toggle">
								<?php esc_html_e( 'Word wrap', 'globus-debug-control' ); ?>
							</label>
						<?php endif; ?>

						<button
							type="button"
							id="gdc-live-toggle"
							class="gdc-btn gdc-btn--surface"
							<?php disabled( $refresh_interval < 1 ); ?>
							title="<?php echo esc_attr( $refresh_interval < 1 ? __( 'Auto-refresh is off. Set an interval on the Settings screen.', 'globus-debug-control' ) : __( 'Auto-refresh when the log file changes', 'globus-debug-control' ) ); ?>"
						>
							<?php echo GDC_UI::icon( 'refresh', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							<?php esc_html_e( 'Live tail', 'globus-debug-control' ); ?>
						</button>

						<?php if ( $exists && $size > 0 ) : ?>
							<a href="
							<?php
							echo esc_url(
								wp_nonce_url(
									GDC_UI::module_url( 'log', array( 'gdc_dl' => '1' ) ),
									'gdc_log_download'
								)
							);
							?>
									" class="gdc-btn gdc-btn--surface">
								<?php echo GDC_UI::icon( 'cloud-download', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
								<?php esc_html_e( 'Download', 'globus-debug-control' ); ?>
							</a>
						<?php endif; ?>

						<div class="gdc-drop gdc-log-tools">
							<button type="button" class="gdc-btn gdc-btn--ghost gdc-drop-trigger" aria-expanded="false" aria-haspopup="true">
								<?php echo GDC_UI::icon( 'sliders', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
								<?php esc_html_e( 'Tools', 'globus-debug-control' ); ?>
								<?php echo GDC_UI::icon( 'chevron', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							</button>
							<div class="gdc-drop-menu gdc-drop-menu--wide" hidden>
								<div class="gdc-log-tool-section">
									<div class="gdc-log-tool-title"><?php esc_html_e( 'Test error', 'globus-debug-control' ); ?></div>
									<div class="gdc-log-tool-row">
										<select id="gdc-error-type" class="gdc-input" aria-label="<?php esc_attr_e( 'Test error type', 'globus-debug-control' ); ?>" <?php disabled( ! $can_generate ); ?>>
											<?php foreach ( $error_type_options as $val => $label ) : ?>
												<?php $gdc_is_suppressed = in_array( $val, $suppressed_types, true ); ?>
												<option value="<?php echo esc_attr( $val ); ?>" <?php disabled( $gdc_is_suppressed ); ?>><?php echo esc_html( $gdc_is_suppressed ? $label . ' - suppressed' : $label ); ?></option>
											<?php endforeach; ?>
										</select>
										<button type="button" id="gdc-generate-error" class="gdc-btn gdc-btn--surface gdc-generate-error" data-type="" <?php disabled( ! $can_generate ); ?> <?php echo $can_generate ? '' : 'title="' . esc_attr__( 'Enable WP_DEBUG and error logging first.', 'globus-debug-control' ) . '"'; ?>>
											<?php echo GDC_UI::icon( 'bolt', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
											<?php esc_html_e( 'Generate', 'globus-debug-control' ); ?>
										</button>
									</div>
									<?php if ( ! $can_generate ) : ?>
										<div class="gdc-log-tool-hint"><?php esc_html_e( 'Enable WP_DEBUG and error logging first.', 'globus-debug-control' ); ?></div>
									<?php endif; ?>
								</div>

								<?php if ( $exists && $size > 0 ) : ?>
									<div class="gdc-log-tool-sep"></div>
									<form method="post">
										<?php wp_nonce_field( self::NONCE_CLEAR ); ?>
										<input type="hidden" name="gdc_clear_log" value="1">
										<button type="submit" class="gdc-btn gdc-btn--danger gdc-btn--block" data-gdc-confirm="<?php esc_attr_e( 'Clear the log file?', 'globus-debug-control' ); ?>">
											<?php echo GDC_UI::icon( 'trash', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
											<?php esc_html_e( 'Clear log', 'globus-debug-control' ); ?>
										</button>
									</form>
								<?php endif; ?>
							</div>
						</div>
					</div>
				</div>

				<form method="get" class="gdc-filterbar gdc-log-filters" role="search">
					<input type="hidden" name="page" value="globus-debug-control">
					<input type="hidden" name="tab" value="log">

					<label class="gdc-filterbar-search" for="gdc-log-search">
						<?php echo GDC_UI::icon( 'search', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<input
							type="search"
							id="gdc-log-search"
							class="gdc-input"
							name="<?php echo esc_attr( self::QUERY_VAR ); ?>"
							value="<?php echo esc_attr( $filters['q'] ); ?>"
							placeholder="<?php esc_attr_e( 'Search message, file or function', 'globus-debug-control' ); ?>"
							aria-label="<?php esc_attr_e( 'Search log', 'globus-debug-control' ); ?>"
						>
					</label>

					<select id="gdc-log-severity" class="gdc-input" name="<?php echo esc_attr( self::SEVERITY_VAR ); ?>" aria-label="<?php esc_attr_e( 'Severity', 'globus-debug-control' ); ?>" title="<?php esc_attr_e( 'Severity', 'globus-debug-control' ); ?>">
						<?php
						$severity_options = array(
							'all'        => __( 'All severities', 'globus-debug-control' ),
							'fatal'      => __( 'Fatal / parse', 'globus-debug-control' ),
							'error'      => __( 'Errors', 'globus-debug-control' ),
							'warning'    => __( 'Warnings', 'globus-debug-control' ),
							'notice'     => __( 'Notices', 'globus-debug-control' ),
							'deprecated' => __( 'Deprecated', 'globus-debug-control' ),
							'cron'       => __( 'Cron', 'globus-debug-control' ),
							'info'       => __( 'Info', 'globus-debug-control' ),
						);

						foreach ( $severity_options as $key => $label ) :
							?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['severity'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>

					<label class="gdc-filterbar-date" for="gdc-log-from">
						<span><?php esc_html_e( 'From', 'globus-debug-control' ); ?></span>
						<input
							type="date"
							id="gdc-log-from"
							class="gdc-input"
							name="<?php echo esc_attr( self::FROM_VAR ); ?>"
							value="<?php echo esc_attr( $from_value ); ?>"
							aria-label="<?php esc_attr_e( 'From date', 'globus-debug-control' ); ?>"
						>
					</label>

					<label class="gdc-filterbar-date" for="gdc-log-to">
						<span><?php esc_html_e( 'To', 'globus-debug-control' ); ?></span>
						<input
							type="date"
							id="gdc-log-to"
							class="gdc-input"
							name="<?php echo esc_attr( self::TO_VAR ); ?>"
							value="<?php echo esc_attr( $to_value ); ?>"
							aria-label="<?php esc_attr_e( 'To date', 'globus-debug-control' ); ?>"
						>
					</label>

					<label class="gdc-check gdc-filterbar-check" for="gdc-log-group">
						<input type="checkbox" id="gdc-log-group" name="<?php echo esc_attr( self::GROUP_VAR ); ?>" value="1" <?php checked( $grouped ); ?>>
						<?php esc_html_e( 'Group identical', 'globus-debug-control' ); ?>
					</label>

					<button type="submit" class="gdc-btn gdc-btn--pri">
						<?php echo GDC_UI::icon( 'search', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<?php esc_html_e( 'Filter', 'globus-debug-control' ); ?>
					</button>

					<?php if ( $has_filters || $grouped ) : ?>
						<a class="gdc-btn gdc-btn--ghost" href="<?php echo esc_url( GDC_UI::module_url( 'log' ) ); ?>">
							<?php esc_html_e( 'Reset', 'globus-debug-control' ); ?>
						</a>
					<?php endif; ?>
				</form>
			</div>

			<?php
			$last_fatal = get_option( 'gdc_last_fatal', null );
			if ( is_array( $last_fatal ) && ! empty( $last_fatal['message'] ) ) :
				$fatal_time = isset( $last_fatal['ts'] ) ? gmdate( 'Y-m-d H:i:s', (int) $last_fatal['ts'] ) : '';
				$fatal_file = isset( $last_fatal['file'] ) ? (string) $last_fatal['file'] : '';
				$fatal_line = isset( $last_fatal['line'] ) ? (int) $last_fatal['line'] : 0;
				?>
				<div class="gdc-alert gdc-alert--danger gdc-alert--compact gdc-mb-3h gdc-last-fatal">
					<?php echo GDC_UI::icon( 'warning', 'gdc-ico--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
					<div class="gdc-last-fatal-details">
						<details>
							<summary class="gdc-last-fatal-summary">
								<span class="gdc-last-fatal-label gdc-fw-semibold"><?php esc_html_e( 'Last fatal error:', 'globus-debug-control' ); ?></span>
								<span class="gdc-last-fatal-msg gdc-mono" title="<?php echo esc_attr( (string) $last_fatal['message'] ); ?>"><?php echo esc_html( (string) $last_fatal['message'] ); ?></span>
								<?php if ( '' !== $fatal_file ) : ?>
									<span class="gdc-last-fatal-meta gdc-mono gdc-fs-2xs"><?php echo esc_html( $fatal_file . ':' . $fatal_line ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $fatal_time ) : ?>
									<span class="gdc-last-fatal-meta gdc-fs-2xs"><?php echo esc_html( $fatal_time ); ?></span>
								<?php endif; ?>
							</summary>
							<pre class="gdc-last-fatal-full"><?php echo esc_html( (string) $last_fatal['message'] ); ?><?php echo '' !== $fatal_file ? "\n\n" . esc_html( $fatal_file . ':' . $fatal_line ) : ''; ?><?php echo '' !== $fatal_time ? "\n" . esc_html( $fatal_time ) : ''; ?></pre>
						</details>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $exists && $size > $max_render_bytes ) : ?>
				<div class="gdc-alert gdc-alert--warning gdc-mb-3h gdc-log-tail-notice">
					<?php esc_html_e( 'The log file is larger than the render limit - only the last 2 MB are shown. Download the full file to inspect everything.', 'globus-debug-control' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $lines ) ) : ?>
				<?php
				$line_data  = array();
				$text_lines = array();
				foreach ( $lines as $i => $line ) {
					$line         = self::mask_secrets( $line );
					$text_lines[] = $line;

					if ( '' === trim( $line ) ) {
						continue;
					}

					$cls        = self::classify_line( $line );
					$location   = self::extract_location( $line );
					$is_visible = 'gdc-log-info' !== $cls || null !== $location || isset( $group_meta[ $i ] );

					if ( ! $is_visible ) {
						continue;
					}

					$entry = array(
						'l' => $i,
						'c' => $cls,
					);

					if ( null !== $location ) {
						$entry['loc'] = $location;
					}

					if ( isset( $group_meta[ $i ] ) ) {
						$group = $group_meta[ $i ];

						$entry['g'] = array(
							'n'     => (int) $group['count'],
							'first' => null !== $group['first'] ? gmdate( 'Y-m-d H:i:s', (int) $group['first'] ) : '',
							'last'  => null !== $group['last'] ? gmdate( 'Y-m-d H:i:s', (int) $group['last'] ) : '',
						);
					}

					$line_data[] = $entry;
				}
				?>
				<div class="gdc-console" id="gdc-log-wrap">
					<textarea id="gdc-log-code" readonly><?php echo esc_textarea( implode( "\n", $text_lines ) ); ?></textarea>
				</div>
				<script type="application/json" id="gdc-log-line-data"><?php echo wp_json_encode( $line_data ); ?></script>

				<?php if ( $total_pages > 1 ) : ?>
					<div class="gdc-row gdc-row--between gdc-mt-3">
						<span class="gdc-dim gdc-fs-xs">
							<?php
							if ( $grouped ) {
								echo esc_html(
									sprintf(
										/* translators: 1: number of groups, 2: number of matching log lines */
										_n( '%1$s group from %2$s matching lines', '%1$s groups from %2$s matching lines', $total, 'globus-debug-control' ),
										number_format_i18n( $total ),
										number_format_i18n( $total_lines )
									)
								);
							} elseif ( $has_filters ) {
								echo esc_html(
									sprintf(
										/* translators: 1: matching log lines, 2: all log lines in the tail window */
										__( '%1$s of %2$s lines match', 'globus-debug-control' ),
										number_format_i18n( $total ),
										number_format_i18n( $total_all )
									)
								);
							} else {
								echo esc_html(
									sprintf(
										/* translators: %s: number of log lines */
										_n( '%s line', '%s lines', $total, 'globus-debug-control' ),
										number_format_i18n( $total )
									)
								);
							}
							?>
						</span>
						<div class="gdc-pager">
							<?php if ( $page > 1 ) : ?>
								<a class="gdc-btn gdc-btn--sm gdc-btn--icon gdc-pager-prev" href="<?php echo esc_url( GDC_UI::module_url( 'log', array_merge( $filter_args, array( 'logpage' => $page - 1 ) ) ) ); ?>" aria-label="<?php esc_attr_e( 'Previous page', 'globus-debug-control' ); ?>">
									<?php echo GDC_UI::icon( 'chevronR', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
								</a>
							<?php endif; ?>
							<span class="gdc-chip"><?php echo esc_html( $page . ' / ' . $total_pages ); ?></span>
							<?php if ( $page < $total_pages ) : ?>
								<a class="gdc-btn gdc-btn--sm gdc-btn--icon" href="<?php echo esc_url( GDC_UI::module_url( 'log', array_merge( $filter_args, array( 'logpage' => $page + 1 ) ) ) ); ?>" aria-label="<?php esc_attr_e( 'Next page', 'globus-debug-control' ); ?>">
									<?php echo GDC_UI::icon( 'chevronR', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
								</a>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>

			<?php else : ?>
				<div class="gdc-card gdc-card-pad gdc-log-empty-state">
					<?php
					if ( $has_filters && $total_all > 0 ) {
						$gdc_empty_text = __( 'No log lines match the current filters.', 'globus-debug-control' );
					} elseif ( ! $debug_state['wp_debug'] ) {
						$gdc_empty_text = __( 'Log file is empty. WP_DEBUG is off, so PHP does not report new errors.', 'globus-debug-control' );
					} elseif ( ! $debug_state['log_enabled'] ) {
						$gdc_empty_text = __( 'Log file is empty. Error logging is disabled in the plugin settings.', 'globus-debug-control' );
					} else {
						$gdc_empty_text = __( 'Log file is empty.', 'globus-debug-control' );
					}

					echo GDC_UI::empty_state( $gdc_empty_text, 'doc' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.

					?>
					<div class="gdc-row gdc-g-2h gdc-row--wrap gdc-mt-3 gdc-log-empty-actions">
						<?php if ( ! $debug_state['logging_active'] ) : ?>
							<a class="gdc-btn gdc-btn--pri gdc-btn--sm" href="<?php echo esc_url( GDC_UI::module_url( 'wpcfg' ) ); ?>">
								<?php echo GDC_UI::icon( 'bolt', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
								<?php esc_html_e( 'Enable logging', 'globus-debug-control' ); ?>
							</a>
						<?php endif; ?>
						<button
							type="button"
							class="gdc-btn gdc-btn--surface gdc-btn--sm gdc-generate-error"
							data-type="fatal"
							<?php disabled( ! $can_generate ); ?>
							<?php if ( ! $can_generate ) : ?>
								title="<?php esc_attr_e( 'Enable WP_DEBUG and error logging first.', 'globus-debug-control' ); ?>"
							<?php endif; ?>
						>
							<?php echo GDC_UI::icon( 'code', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							<?php esc_html_e( 'Send test error', 'globus-debug-control' ); ?>
						</button>
					</div>
					<?php

					if ( $has_filters && $total_all > 0 ) :
						?>
						<p class="gdc-mt-2">
							<a class="gdc-btn gdc-btn--surface gdc-btn--sm" href="<?php echo esc_url( GDC_UI::module_url( 'log' ) ); ?>">
								<?php esc_html_e( 'Reset filters', 'globus-debug-control' ); ?>
							</a>
						</p>
						<?php
					endif;
					?>
				</div>
			<?php endif; ?>

			<?php
			$fatal_history = get_option( 'gdc_fatal_history', array() );
			$fatal_history = is_array( $fatal_history ) ? array_values( array_filter( $fatal_history, 'is_array' ) ) : array();

			if ( ! empty( $fatal_history ) ) :
				?>
				<details class="gdc-card gdc-fatal-history gdc-mt-3h">
					<summary class="gdc-card-pad gdc-row gdc-row--between gdc-g-3 gdc-row--wrap">
						<span class="gdc-fw-semibold"><?php esc_html_e( 'Fatal history', 'globus-debug-control' ); ?></span>
						<?php echo GDC_UI::chip( sprintf( '%d', count( $fatal_history ) ), 'red' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
					</summary>
					<div class="gdc-table-wrap">
						<table class="gdc-table gdc-fatal-history-table">
							<thead>
								<tr>
									<th class="gdc-col-time"><?php esc_html_e( 'Time', 'globus-debug-control' ); ?></th>
									<th><?php esc_html_e( 'Fatal error', 'globus-debug-control' ); ?></th>
									<th class="gdc-col-when"><?php esc_html_e( 'Location', 'globus-debug-control' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( array_slice( $fatal_history, 0, 20 ) as $fatal_row ) : ?>
									<?php
									$row_file = isset( $fatal_row['file'] ) ? (string) $fatal_row['file'] : '';
									$row_line = isset( $fatal_row['line'] ) ? (int) $fatal_row['line'] : 0;
									?>
									<tr>
										<td class="gdc-mono gdc-fs-2xs gdc-nowrap"><?php echo esc_html( gmdate( 'Y-m-d H:i:s', (int) ( $fatal_row['ts'] ?? 0 ) ) ); ?></td>
										<td class="gdc-mono gdc-fs-2xs"><?php echo esc_html( (string) ( $fatal_row['message'] ?? '' ) ); ?></td>
										<td class="gdc-mono gdc-fs-2xs"><?php echo '' !== $row_file ? esc_html( $row_file . ':' . $row_line ) : '&mdash;'; ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<form method="post" class="gdc-card-pad">
						<?php wp_nonce_field( self::NONCE_FATAL ); ?>
						<input type="hidden" name="gdc_clear_fatal" value="1">
						<button type="submit" class="gdc-btn gdc-btn--danger gdc-btn--sm" data-gdc-confirm="<?php esc_attr_e( 'Clear the fatal history and the last fatal error?', 'globus-debug-control' ); ?>">
							<?php echo GDC_UI::icon( 'trash', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							<?php esc_html_e( 'Clear fatal history', 'globus-debug-control' ); ?>
						</button>
					</form>
				</details>
			<?php endif; ?>

			<div class="gdc-modal-overlay" id="gdc-context-modal" hidden>
				<div class="gdc-modal" role="dialog" aria-modal="true" aria-labelledby="gdc-context-title">
					<div class="gdc-modal-header">
						<h3 class="gdc-modal-title" id="gdc-context-title"><?php esc_html_e( 'Code context', 'globus-debug-control' ); ?></h3>
						<button type="button" class="gdc-btn gdc-btn--ghost gdc-btn--icon" data-gdc-context-close aria-label="<?php esc_attr_e( 'Close', 'globus-debug-control' ); ?>">
							<?php echo GDC_UI::icon( 'x', 'gdc-ico--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						</button>
					</div>
					<div class="gdc-modal-body gdc-context-body">
						<div class="gdc-context-path gdc-mono" id="gdc-context-path"></div>
						<div class="gdc-context-code gdc-mono" id="gdc-context-code" role="region" aria-live="polite"></div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Returns a CSS class name corresponding to the severity of a log line.
	 *
	 * @param string $line Single log line text.
	 * @return string CSS class handle (e.g. "gdc-log-fatal", "gdc-log-warning").
	 */
	public static function classify_line( string $line ): string {
		$lower = strtolower( $line );

		if ( strpos( $lower, 'fatal error' ) !== false || strpos( $lower, 'parse error' ) !== false ) {
			return 'gdc-log-fatal';
		}

		if ( strpos( $lower, 'php warning' ) !== false ) {
			return 'gdc-log-warning';
		}

		if ( strpos( $lower, 'php notice' ) !== false || strpos( $lower, 'php deprecated' ) !== false ) {
			return 'gdc-log-notice';
		}

		if ( preg_match( '/\bcron\b/', $lower ) ) {
			return 'gdc-log-cron';
		}

		return 'gdc-log-info';
	}

	/**
	 * Returns the severity keys accepted by the log filter.
	 *
	 * Kept separate from classify_line(): the CSS class folds deprecated
	 * messages into the notice colour, while the filter exposes them as their
	 * own severity.
	 *
	 * @return string[]
	 */
	public static function severity_keys(): array {
		return array( 'fatal', 'error', 'warning', 'notice', 'deprecated', 'cron', 'info' );
	}

	/**
	 * Returns the filter severity of a single log line.
	 *
	 * @param string $line Single log line text.
	 * @return string One of severity_keys().
	 */
	public static function severity_key( string $line ): string {
		$lower = strtolower( $line );

		if (
			strpos( $lower, 'fatal error' ) !== false
			|| strpos( $lower, 'parse error' ) !== false
			|| strpos( $lower, 'compile error' ) !== false
		) {
			return 'fatal';
		}

		if (
			preg_match( '/php\s+(?:recoverable\s+)?error\b/', $lower )
			|| preg_match( '/uncaught\s+[a-z0-9_\\\\]*(?:exception|error|throwable)\b/', $lower )
		) {
			return 'error';
		}

		if ( strpos( $lower, 'php warning' ) !== false ) {
			return 'warning';
		}

		if ( strpos( $lower, 'php deprecated' ) !== false ) {
			return 'deprecated';
		}

		if ( strpos( $lower, 'php notice' ) !== false ) {
			return 'notice';
		}

		if ( preg_match( '/\bcron\b/', $lower ) ) {
			return 'cron';
		}

		return 'info';
	}

	/**
	 * Masks common secret values before a log line is displayed or exported.
	 *
	 * The file on disk is never modified; this only protects the viewer, the
	 * CSV export and anything pasted from them.
	 *
	 * @param string $line Raw log line.
	 * @return string Line with secret values replaced by ***.
	 */
	public static function mask_secrets( string $line ): string {
		$names = 'DB_PASSWORD|DB_USER|AUTH_KEY|SECURE_AUTH_KEY|LOGGED_IN_KEY|NONCE_KEY|AUTH_SALT|SECURE_AUTH_SALT|LOGGED_IN_SALT|NONCE_SALT|API_KEY|SECRET_KEY|ACCESS_TOKEN|CLIENT_SECRET';

		$patterns = array(
			'/(\b(?:' . $names . ')\b\s*[:=]\s*)([\'"])[^\'"]*\2/i',
			'/(define\s*\(\s*[\'"](?:' . $names . ')[\'"]\s*,\s*)([\'"])[^\'"]*\2/i',
			'/\b(Bearer\s+)[A-Za-z0-9\-._~+\/]+=*/i',
			'/([?&](?:api_key|apikey|access_token|token|secret|password|passwd|client_secret|sig|signature|key)=)[^&\s"\']+/i',
			'#(https?://)[^/\s:@]+:[^/\s@]+@#i',
		);

		$replacements = array(
			'$1$2***$2',
			'$1$2***$2',
			'$1***',
			'$1***',
			'$1***:***@',
		);

		$masked = preg_replace( $patterns, $replacements, $line );

		return is_string( $masked ) ? $masked : $line;
	}

	/**
	 * Parses the leading `[12-Apr-2026 10:00:00 UTC]` stamp of a log line.
	 *
	 * @param string $line Single log line text.
	 * @return int|null Unix timestamp in UTC, or null when the line has no stamp.
	 */
	public static function parse_log_timestamp( string $line ): ?int {
		if ( ! preg_match( '/^\s*\[(\d{1,2})-([A-Za-z]{3})-(\d{4}) (\d{2}:\d{2}:\d{2})(?: ([^\]]+))?\]/', $line, $matches ) ) {
			return null;
		}

		$timezone = new \DateTimeZone( 'UTC' );

		if ( ! empty( $matches[5] ) ) {
			try {
				$timezone = new \DateTimeZone( trim( $matches[5] ) );
			} catch ( \Exception $e ) {
				$timezone = new \DateTimeZone( 'UTC' );
			}
		}

		$parsed = \DateTimeImmutable::createFromFormat(
			'!d-M-Y H:i:s',
			$matches[1] . '-' . $matches[2] . '-' . $matches[3] . ' ' . $matches[4],
			$timezone
		);

		return false !== $parsed ? $parsed->getTimestamp() : null;
	}

	/**
	 * Filters log lines by search term, severity and an optional date range.
	 *
	 * Lines without a parsable timestamp are dropped when either date bound is
	 * set: they cannot be placed on the timeline.
	 *
	 * @param string[] $lines    Log lines, newest first.
	 * @param string   $query    Case-insensitive substring, empty means any.
	 * @param string   $severity Severity key, or "all".
	 * @param int|null $from     Start of the range (inclusive), UTC timestamp.
	 * @param int|null $to       End of the range (inclusive), UTC timestamp.
	 * @return string[] Matching lines.
	 */
	public static function filter_lines( array $lines, string $query = '', string $severity = 'all', ?int $from = null, ?int $to = null ): array {
		$filtered = array();
		$has_date = null !== $from || null !== $to;

		foreach ( $lines as $line ) {
			if ( '' !== $query && ! self::line_contains( $line, $query ) ) {
				continue;
			}

			if ( 'all' !== $severity && self::severity_key( $line ) !== $severity ) {
				continue;
			}

			if ( $has_date ) {
				$timestamp = self::parse_log_timestamp( $line );

				if ( null === $timestamp ) {
					continue;
				}

				if ( null !== $from && $timestamp < $from ) {
					continue;
				}

				if ( null !== $to && $timestamp > $to ) {
					continue;
				}
			}

			$filtered[] = $line;
		}

		return $filtered;
	}

	/**
	 * Normalises raw filter input and clamps every value to a known range.
	 *
	 * @param array<string, mixed> $raw Keys: q, severity, from, to.
	 * @return array{q: string, severity: string, from: int|null, to: int|null}
	 */
	public static function normalize_filters( array $raw ): array {
		$query = isset( $raw['q'] ) ? sanitize_text_field( (string) $raw['q'] ) : '';
		$query = trim( $query );

		$severity = isset( $raw['severity'] ) ? sanitize_key( (string) $raw['severity'] ) : 'all';

		if ( 'all' !== $severity && ! in_array( $severity, self::severity_keys(), true ) ) {
			$severity = 'all';
		}

		$from = isset( $raw['from'] ) ? self::parse_filter_date( (string) $raw['from'], false ) : null;
		$to   = isset( $raw['to'] ) ? self::parse_filter_date( (string) $raw['to'], true ) : null;

		if ( null !== $from && null !== $to && $from > $to ) {
			$tmp  = $from;
			$from = $to;
			$to   = $tmp;
		}

		return array(
			'q'        => $query,
			'severity' => $severity,
			'from'     => $from,
			'to'       => $to,
		);
	}

	/**
	 * Returns true when the given log filter would change the default view.
	 *
	 * @param array{q: string, severity: string, from: int|null, to: int|null} $filters Normalised filters.
	 * @return bool
	 */
	public static function filters_active( array $filters ): bool {
		return '' !== $filters['q'] || 'all' !== $filters['severity'] || null !== $filters['from'] || null !== $filters['to'];
	}

	/**
	 * Parses a YYYY-MM-DD value into a UTC timestamp.
	 *
	 * @param string $value     Date string from the form.
	 * @param bool   $end_of_day Whether to return the end of that day.
	 * @return int|null Timestamp, or null for an invalid date.
	 */
	private static function parse_filter_date( string $value, bool $end_of_day ): ?int {
		$value = trim( $value );

		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return null;
		}

		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new \DateTimeZone( 'UTC' ) );

		if ( false === $date || $date->format( 'Y-m-d' ) !== $value ) {
			return null;
		}

		if ( $end_of_day ) {
			$date = $date->setTime( 23, 59, 59 );
		}

		return $date->getTimestamp();
	}

	/**
	 * Case-insensitive substring search with an mbstring fallback.
	 *
	 * @param string $haystack Line text.
	 * @param string $needle   Search term.
	 * @return bool
	 */
	private static function line_contains( string $haystack, string $needle ): bool {
		if ( function_exists( 'mb_stripos' ) ) {
			return false !== mb_stripos( $haystack, $needle, 0, 'UTF-8' );
		}

		return false !== stripos( $haystack, $needle );
	}

	/**
	 * Reads and normalises the log filter from the current request.
	 *
	 * Read-only view state; no nonce is required and nothing is mutated.
	 *
	 * @return array{q: string, severity: string, from: int|null, to: int|null}
	 */
	private static function get_request_filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		return self::normalize_filters(
			array(
				'q'        => isset( $_GET[ self::QUERY_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_VAR ] ) ) : '',
				'severity' => isset( $_GET[ self::SEVERITY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ self::SEVERITY_VAR ] ) ) : 'all',
				'from'     => isset( $_GET[ self::FROM_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::FROM_VAR ] ) ) : '',
				'to'       => isset( $_GET[ self::TO_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::TO_VAR ] ) ) : '',
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Builds query arguments that preserve the active filters in links.
	 *
	 * @param array{q: string, severity: string, from: int|null, to: int|null} $filters Normalised filters.
	 * @param bool                                                             $grouped Whether grouping is enabled.
	 * @return array<string, string>
	 */
	private static function filter_query_args( array $filters, bool $grouped = false ): array {
		$args = array();

		if ( '' !== $filters['q'] ) {
			$args[ self::QUERY_VAR ] = $filters['q'];
		}

		if ( 'all' !== $filters['severity'] ) {
			$args[ self::SEVERITY_VAR ] = $filters['severity'];
		}

		if ( null !== $filters['from'] ) {
			$args[ self::FROM_VAR ] = gmdate( 'Y-m-d', $filters['from'] );
		}

		if ( null !== $filters['to'] ) {
			$args[ self::TO_VAR ] = gmdate( 'Y-m-d', $filters['to'] );
		}

		if ( $grouped ) {
			$args[ self::GROUP_VAR ] = '1';
		}

		return $args;
	}

	/**
	 * Returns the string used to decide whether two log lines belong together.
	 *
	 * The leading timestamp and a trailing memory suffix are ignored so the
	 * same message repeated at different times forms one group.
	 *
	 * @param string $line Single log line text.
	 * @return string Normalised group key.
	 */
	public static function group_key( string $line ): string {
		$key = (string) preg_replace(
			'/^\s*\[\d{1,2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2}(?: [^\]]+)?\]\s*/',
			'',
			$line
		);

		$key = (string) preg_replace( '/\s+\[memory:\s*[^\]]*\]\s*$/i', '', $key );

		return trim( $key );
	}

	/**
	 * Collapses repeated lines into groups, keeping the first (newest) line.
	 *
	 * @param string[] $lines Log lines, newest first.
	 * @return array<int, array{line: string, count: int, first: int|null, last: int|null}>
	 */
	public static function group_lines( array $lines ): array {
		$groups = array();

		foreach ( $lines as $line ) {
			$key = self::group_key( $line );

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'line'  => $line,
					'count' => 0,
					'first' => null,
					'last'  => null,
				);
			}

			++$groups[ $key ]['count'];

			$timestamp = self::parse_log_timestamp( $line );

			if ( null === $timestamp ) {
				continue;
			}

			if ( null === $groups[ $key ]['last'] || $timestamp > $groups[ $key ]['last'] ) {
				$groups[ $key ]['last'] = $timestamp;
			}

			if ( null === $groups[ $key ]['first'] || $timestamp < $groups[ $key ]['first'] ) {
				$groups[ $key ]['first'] = $timestamp;
			}
		}

		return array_values( $groups );
	}
}


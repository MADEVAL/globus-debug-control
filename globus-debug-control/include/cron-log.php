<?php
/**
 * GLOBUS Debug Control - Cron Run Log
 *
 * Records what actually happened during a WP-Cron run: duration, fatal errors
 * and the number of outgoing HTTP API and wp_mail() calls. Entries are stored in
 * a transient (same 6h window and entry cap as the HTTP log) and can be created
 * both by the real cron runner and by the "Run now" action in the Cron Tasks
 * screen. Capturing must be explicitly enabled.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captures per-event WP-Cron runs for the Cron Tasks screen.
 *
 * @package GlobusDebugControl
 */
final class GDC_Cron_Log {

	/** Default maximum number of runs kept in the transient. */
	public const DEFAULT_MAX_ENTRIES = 100;

	/** Transient key for captured runs. */
	private const TRANSIENT_LOG = 'gdc_cron_log';

	/** Option key for the enabled/disabled flag. */
	private const OPT_CAPTURING = 'gdc_cron_log_capturing';

	/** Option used as a short-lived write lock for the log transient. */
	private const LOCK_OPTION = 'gdc_cron_log_lock';

	/** AJAX nonces. */
	private const NONCE_CLEAR  = 'gdc_cron_log_clear';
	private const NONCE_TOGGLE = 'gdc_cron_log_toggle';

	/** Entry lifetime, matching the HTTP log so both age out together. */
	private const TTL = 21600; // 6 hours.

	/** Error types that mark an unfinished run as failed. */
	private const FATAL_TYPES = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );

	/** Longest error text stored with a failed run. */
	private const MAX_ERROR_LENGTH = 300;

	/**
	 * Open run frames, oldest first. Each frame holds hook, source, ts, start,
	 * http and mail counters.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $stack = array();

	/**
	 * Whether the shutdown flush handler is registered.
	 *
	 * @var bool
	 */
	private static bool $shutdown_registered = false;

	/**
	 * Whether the HTTP and mail counters are attached.
	 *
	 * @var bool
	 */
	private static bool $counters_attached = false;

	// -------------------------------------------------------------------------
	// State
	// -------------------------------------------------------------------------

	/**
	 * Returns true when cron run capturing is currently enabled.
	 */
	public static function is_capturing(): bool {
		return (bool) get_option( self::OPT_CAPTURING, false );
	}

	/**
	 * Enables or disables cron run capturing.
	 *
	 * @param bool $enabled Whether to enable capturing.
	 */
	public static function set_capturing( bool $enabled ): void {
		if ( $enabled ) {
			update_option( self::OPT_CAPTURING, 1, false );
		} else {
			delete_option( self::OPT_CAPTURING );
		}
	}

	/**
	 * Returns the configured number of runs kept in the log.
	 *
	 * @return int
	 */
	public static function max_entries(): int {
		$options = \Globus_Debug_Control::instance()->get_options();
		$limit   = (int) ( $options['cron_log_max_entries'] ?? self::DEFAULT_MAX_ENTRIES );

		return max( 50, min( 2000, $limit ) );
	}

	/**
	 * Clears the captured run log.
	 */
	public static function clear(): void {
		delete_transient( self::TRANSIENT_LOG );
	}

	/**
	 * Returns all captured runs, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_log(): array {
		$log = get_transient( self::TRANSIENT_LOG );

		return is_array( $log ) ? $log : array();
	}

	/**
	 * Returns the most recent run per hook, keyed by hook name.
	 *
	 * Built from the single stored log so the schedule table needs no extra
	 * lookups.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function last_run_by_hook(): array {
		$map = array();

		foreach ( self::get_log() as $entry ) {
			$hook = (string) ( $entry['hook'] ?? '' );

			if ( '' !== $hook && ! isset( $map[ $hook ] ) ) {
				$map[ $hook ] = $entry;
			}
		}

		return $map;
	}

	/**
	 * Resets in-memory tracing state. Used by tests.
	 */
	public static function reset(): void {
		self::$stack               = array();
		self::$shutdown_registered = false;
		self::$counters_attached   = false;
	}

	// -------------------------------------------------------------------------
	// Tracing
	// -------------------------------------------------------------------------

	/**
	 * Attaches run boundaries to due cron events during a WP-Cron request.
	 *
	 * Core fires no per-event hook, so a start marker at the lowest priority and
	 * an end marker at the highest bracket each event's callbacks. A missing end
	 * marker means the event died (fatal error or timeout), which the shutdown
	 * handler records.
	 *
	 * Boundaries are attached while `init` is still running, before many plugins
	 * register their callbacks, so whether a hook actually has callbacks is
	 * checked when the start marker fires. Orphaned hooks therefore cost two
	 * callbacks and record nothing.
	 */
	public static function maybe_trace(): void {
		if ( ! self::is_capturing() || ! wp_doing_cron() ) {
			return;
		}

		$crons = _get_cron_array();

		if ( empty( $crons ) ) {
			return;
		}

		$now      = time();
		$attached = array();

		foreach ( $crons as $timestamp => $hooks ) {
			if ( (int) $timestamp > $now ) {
				continue;
			}

			foreach ( array_keys( (array) $hooks ) as $hook ) {
				$hook = (string) $hook;

				if ( isset( $attached[ $hook ] ) ) {
					continue;
				}
				$attached[ $hook ] = true;

				add_action( $hook, self::start_callback( $hook ), -PHP_INT_MAX, 99 );
				add_action( $hook, self::end_callback( $hook ), PHP_INT_MAX, 99 );
			}
		}
	}

	/**
	 * Returns the callback that opens a run frame for a hook.
	 *
	 * @param string $hook Cron hook name.
	 * @return callable
	 */
	private static function start_callback( string $hook ): callable {
		return static function () use ( $hook ): void {
			global $wp_filter;

			// Callbacks may be registered after this marker was attached.
			if ( empty( $wp_filter[ $hook ] ) ) {
				return;
			}

			self::begin_run( $hook, 'cron' );
		};
	}

	/**
	 * Returns the callback that closes the run frame for a hook.
	 *
	 * @param string $hook Cron hook name.
	 * @return callable
	 */
	private static function end_callback( string $hook ): callable {
		return static function () use ( $hook ): void {
			self::end_run( $hook );
		};
	}

	/**
	 * Opens a run frame. No-op when capturing is disabled.
	 *
	 * @param string $hook   Cron hook name.
	 * @param string $source 'cron' for the runner, 'manual' for the Run now action.
	 */
	public static function begin_run( string $hook, string $source = 'cron' ): void {
		if ( ! self::is_capturing() ) {
			return;
		}

		self::attach_counters();

		if ( ! self::$shutdown_registered ) {
			register_shutdown_function( array( self::class, 'flush_incomplete' ) );
			self::$shutdown_registered = true;
		}

		self::$stack[] = array(
			'hook'   => $hook,
			'source' => $source,
			'ts'     => time(),
			'start'  => microtime( true ),
			'http'   => 0,
			'mail'   => 0,
		);
	}

	/**
	 * Closes the most recent run frame and stores an "ok" entry.
	 *
	 * With a hook name, the frame is closed only when it belongs to that hook:
	 * the start marker is skipped for orphaned hooks, and the matching end
	 * marker must not close an unrelated outer frame.
	 *
	 * @param string $hook Cron hook name, or an empty string to close the top frame.
	 */
	public static function end_run( string $hook = '' ): void {
		if ( empty( self::$stack ) ) {
			return;
		}

		$index = count( self::$stack ) - 1;

		if ( '' !== $hook && (string) self::$stack[ $index ]['hook'] !== $hook ) {
			return;
		}

		$frame = array_pop( self::$stack );

		self::record( $frame, 'ok', '' );
	}

	/**
	 * Stores every still-open frame as failed at shutdown.
	 *
	 * A frame that never reached its end marker means the request ended inside
	 * the event: a fatal error (recorded with its message) or an exit/timeout.
	 *
	 * @param array{type?: int, message?: string}|null $last_error Optional error payload (defaults to error_get_last()).
	 */
	public static function flush_incomplete( ?array $last_error = null ): void {
		if ( empty( self::$stack ) ) {
			return;
		}

		if ( null === $last_error ) {
			$last_error = error_get_last();
		}

		$fatal = is_array( $last_error )
			&& isset( $last_error['type'] )
			&& in_array( (int) $last_error['type'], self::FATAL_TYPES, true );

		$message = $fatal ? self::normalize_error_message( (string) ( $last_error['message'] ?? '' ) ) : '';

		while ( ! empty( self::$stack ) ) {
			$frame = array_pop( self::$stack );
			self::record( $frame, $fatal ? 'fatal' : 'stopped', $message );
		}
	}

	/**
	 * Increments a counter on the innermost open frame.
	 *
	 * @param string $counter Frame key: 'http' or 'mail'.
	 */
	private static function bump( string $counter ): void {
		$index = count( self::$stack ) - 1;

		if ( $index < 0 ) {
			return;
		}

		self::$stack[ $index ][ $counter ] = (int) self::$stack[ $index ][ $counter ] + 1;
	}

	/**
	 * Counts an outgoing HTTP API response while a run is open.
	 *
	 * @param mixed  $response HTTP response, unused.
	 * @param string $context  'response' or 'redirect'.
	 */
	public static function count_http( $response = null, string $context = 'response' ): void {
		if ( 'response' === $context ) {
			self::bump( 'http' );
		}
	}

	/**
	 * Counts a wp_mail() call while a run is open.
	 *
	 * Registered on the pre_wp_mail filter: the original value is returned
	 * unchanged, so no mail behaviour is altered.
	 *
	 * @param mixed $pre  Short-circuit value.
	 * @return mixed The unchanged pre value.
	 */
	public static function count_mail( $pre = null ) {
		self::bump( 'mail' );

		return $pre;
	}

	/**
	 * Registers the HTTP and mail counters once per request.
	 */
	private static function attach_counters(): void {
		if ( self::$counters_attached ) {
			return;
		}

		self::$counters_attached = true;

		add_action( 'http_api_debug', array( self::class, 'count_http' ), 10, 5 );
		add_filter( 'pre_wp_mail', array( self::class, 'count_mail' ), 10, 1 );
	}

	// -------------------------------------------------------------------------
	// Storage
	// -------------------------------------------------------------------------

	/**
	 * Turns an open frame into a stored entry.
	 *
	 * @param array<string, mixed> $frame  Open frame.
	 * @param string               $status 'ok', 'fatal' or 'stopped'.
	 * @param string               $error  Error message for failed runs.
	 */
	private static function record( array $frame, string $status, string $error ): void {
		$entry = array(
			'ts'       => (int) ( $frame['ts'] ?? time() ),
			'hook'     => (string) ( $frame['hook'] ?? '' ),
			'duration' => round( microtime( true ) - (float) ( $frame['start'] ?? microtime( true ) ), 3 ),
			'status'   => $status,
			'http'     => (int) ( $frame['http'] ?? 0 ),
			'mail'     => (int) ( $frame['mail'] ?? 0 ),
			'source'   => (string) ( $frame['source'] ?? 'cron' ),
			'error'    => $error,
		);

		$locked = false;

		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			if ( self::acquire_lock() ) {
				$locked = true;
				break;
			}

			usleep( 5000 );
		}

		$log = get_transient( self::TRANSIENT_LOG );

		if ( ! is_array( $log ) ) {
			$log = array();
		}

		array_unshift( $log, $entry );
		$log = array_slice( $log, 0, self::max_entries() );
		set_transient( self::TRANSIENT_LOG, $log, self::TTL );

		if ( $locked ) {
			self::release_lock();
		}
	}

	/**
	 * Condenses a fatal error message to a single line of bounded length.
	 *
	 * @param string $message Raw message.
	 * @return string
	 */
	private static function normalize_error_message( string $message ): string {
		$message = (string) preg_replace( '/\s+/', ' ', trim( $message ) );

		if ( strlen( $message ) > self::MAX_ERROR_LENGTH ) {
			$message = substr( $message, 0, self::MAX_ERROR_LENGTH - 3 ) . '...';
		}

		return $message;
	}

	/**
	 * Takes a short-lived option lock around a read-modify-write cycle.
	 *
	 * The option API is used because it is available without a persistent
	 * object cache; a stale lock older than 5 seconds is reclaimed.
	 *
	 * @return bool True when the lock was acquired.
	 */
	private static function acquire_lock(): bool {
		$stale = get_option( self::LOCK_OPTION, 0 );

		if ( $stale && ( time() - (int) $stale ) > 5 ) {
			delete_option( self::LOCK_OPTION );
		}

		return (bool) add_option( self::LOCK_OPTION, time(), '', false );
	}

	/**
	 * Releases the log write lock.
	 */
	private static function release_lock(): void {
		delete_option( self::LOCK_OPTION );
	}

	// -------------------------------------------------------------------------
	// AJAX
	// -------------------------------------------------------------------------

	/**
	 * Registers AJAX action hooks for the cron run log.
	 */
	public static function register_ajax_hooks(): void {
		add_action( 'wp_ajax_gdc_cron_log_clear', array( self::class, 'ajax_clear' ) );
		add_action( 'wp_ajax_gdc_cron_log_toggle', array( self::class, 'ajax_toggle' ) );
	}

	/**
	 * AJAX handler: clears the captured run log.
	 */
	public static function ajax_clear(): void {
		check_ajax_referer( self::NONCE_CLEAR );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}

		self::clear();
		wp_send_json_success();
	}

	/**
	 * AJAX handler: enables or disables cron run capturing.
	 */
	public static function ajax_toggle(): void {
		check_ajax_referer( self::NONCE_TOGGLE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}

		$enable = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );
		self::set_capturing( $enable );
		wp_send_json_success( array( 'capturing' => $enable ) );
	}
}

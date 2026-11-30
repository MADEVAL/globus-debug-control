<?php
/**
 * GLOBUS Debug Control - Fatal email alerts
 *
 * Sends a deduplicated email when a fatal error is recorded, with a per-hour
 * rate limit and an admin test button.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends fatal error alert emails.
 *
 * @package GlobusDebugControl
 */
final class GDC_Fatal_Mailer {

	private const NONCE_TEST = 'gdc_fatal_mail_test';

	/**
	 * Returns true when fatal email alerts are enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		$options = \Globus_Debug_Control::instance()->get_options();

		return ! empty( $options['enabled'] ) && ! empty( $options['fatal_email_enabled'] );
	}

	/**
	 * Returns the configured recipient, falling back to the admin email.
	 *
	 * @return string Valid email address, or an empty string.
	 */
	public static function recipient(): string {
		$options   = \Globus_Debug_Control::instance()->get_options();
		$recipient = isset( $options['fatal_email_recipient'] ) ? trim( (string) $options['fatal_email_recipient'] ) : '';

		if ( '' === $recipient ) {
			$recipient = (string) get_option( 'admin_email', '' );
		}

		return is_email( $recipient ) ? $recipient : '';
	}

	/**
	 * Sends an alert for one fatal record.
	 *
	 * @param array<string, mixed> $record  Fatal record.
	 * @param bool                 $is_test Whether this is the admin test email.
	 * @return bool True when wp_mail accepted the message.
	 */
	public static function send( array $record, bool $is_test = false ): bool {
		if ( ! $is_test && ! self::is_enabled() ) {
			return false;
		}

		$recipient = self::recipient();

		if ( '' === $recipient ) {
			return false;
		}

		$dedupe_key = 'gdc_fatal_mail_' . md5(
			(string) ( $record['message'] ?? '' ) . '|' . (string) ( $record['file'] ?? '' ) . '|' . (string) ( $record['line'] ?? 0 )
		);
		$rate_key   = 'gdc_fatal_mail_rate_' . gmdate( 'YmdH' );
		$limit      = max( 1, (int) ( \Globus_Debug_Control::instance()->get_options()['fatal_email_max_per_hour'] ?? 5 ) );

		if ( ! $is_test ) {
			if ( false !== get_transient( $dedupe_key ) ) {
				return false;
			}

			if ( (int) get_transient( $rate_key ) >= $limit ) {
				return false;
			}
		}

		$site    = (string) get_option( 'blogname', 'WordPress' );
		$subject = sprintf(
			/* translators: 1: site name, 2: fatal error message */
			__( '[%1$s] Fatal error: %2$s', 'globus-debug-control' ),
			$site,
			self::short_message( (string) ( $record['message'] ?? '' ) )
		);

		$body = sprintf(
			/* translators: 1: site name, 2: time, 3: message, 4: file, 5: line, 6: log URL */
			__( "A fatal error was recorded on %1\$s.\n\nTime: %2\$s\nMessage: %3\$s\nLocation: %4\$s:%5\$s\n\nOpen the error log: %6\$s\n", 'globus-debug-control' ),
			$site,
			gmdate( 'Y-m-d H:i:s', (int) ( $record['ts'] ?? time() ) ),
			(string) ( $record['message'] ?? '' ),
			(string) ( $record['file'] ?? '' ),
			(string) ( $record['line'] ?? 0 ),
			GDC_UI::module_url( 'log' )
		);

		$sent = wp_mail( $recipient, $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8' ) );

		if ( $sent && ! $is_test ) {
			set_transient( $dedupe_key, 1, HOUR_IN_SECONDS );
			set_transient( $rate_key, (int) get_transient( $rate_key ) + 1, HOUR_IN_SECONDS );
			delete_option( 'gdc_fatal_mail_failures' );
			delete_option( 'gdc_fatal_mail_circuit' );
		}

		if ( ! $sent && ! $is_test ) {
			$failures = (int) get_option( 'gdc_fatal_mail_failures', 0 ) + 1;
			update_option( 'gdc_fatal_mail_failures', $failures, false );

			// Circuit breaker: three consecutive failures disable alerts instead
			// of retrying on every fatal and hammering a broken mail setup.
			if ( $failures >= 3 ) {
				\Globus_Debug_Control::instance()->update_options( array( 'fatal_email_enabled' => 0 ) );
				update_option( 'gdc_fatal_mail_circuit', time(), false );
			}
		}

		return (bool) $sent;
	}

	/**
	 * Sends an alert for a fatal record without checking the enabled switch.
	 *
	 * @param array<string, mixed> $record Fatal record.
	 */
	public static function maybe_send( array $record ): void {
		if ( ! self::is_enabled() ) {
			return;
		}

		self::send( $record );
	}

	/**
	 * Truncates a fatal message for the email subject.
	 *
	 * @param string $message Full message.
	 * @return string
	 */
	private static function short_message( string $message ): string {
		$message = trim( preg_replace( '/\s+/', ' ', $message ) ?? $message );

		return strlen( $message ) > 80 ? substr( $message, 0, 77 ) . '...' : $message;
	}

	/**
	 * AJAX handler: sends a test fatal email.
	 */
	public static function ajax_send_test(): void {
		check_ajax_referer( self::NONCE_TEST );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( array( 'message' => __( 'Forbidden', 'globus-debug-control' ) ), 403 );
		}

		if ( '' === self::recipient() ) {
			wp_send_json_error( array( 'message' => __( 'Set a valid recipient email first.', 'globus-debug-control' ) ), 400 );
		}

		$record = array(
			'ts'      => time(),
			'message' => __( 'Test fatal error from GLOBUS Debug Control.', 'globus-debug-control' ),
			'file'    => __FILE__,
			'line'    => __LINE__,
		);

		if ( self::send( $record, true ) ) {
			wp_send_json_success( array( 'recipient' => self::recipient() ) );
		}

		wp_send_json_error( array( 'message' => __( 'wp_mail() rejected the message. Check the site mail configuration.', 'globus-debug-control' ) ), 500 );
	}
}

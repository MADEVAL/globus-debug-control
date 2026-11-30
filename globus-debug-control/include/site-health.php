<?php
/**
 * GLOBUS Debug Control - Site Health tests
 *
 * Adds debug-specific checks to Tools - Site Health.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and evaluates the plugin's Site Health tests.
 *
 * @package GlobusDebugControl
 */
final class GDC_Site_Health {

	/** Log size that recommends rotation (10 MB). */
	private const LOG_SIZE_WARN = 10485760;

	/**
	 * Adds the plugin tests to the Site Health direct test list.
	 *
	 * @param array<string, mixed> $tests Existing tests.
	 * @return array<string, mixed>
	 */
	public static function register_tests( array $tests ): array {
		$tests['direct']['gdc_log_writable'] = array(
			'label' => __( 'GLOBUS Debug Control: debug log is writable', 'globus-debug-control' ),
			'test'  => array( self::class, 'test_log_writable' ),
		);

		$tests['direct']['gdc_log_size'] = array(
			'label' => __( 'GLOBUS Debug Control: debug log size', 'globus-debug-control' ),
			'test'  => array( self::class, 'test_log_size' ),
		);

		$tests['direct']['gdc_debug_display'] = array(
			'label' => __( 'GLOBUS Debug Control: error display', 'globus-debug-control' ),
			'test'  => array( self::class, 'test_debug_display' ),
		);

		$tests['direct']['gdc_debug_mode'] = array(
			'label' => __( 'GLOBUS Debug Control: debug mode', 'globus-debug-control' ),
			'test'  => array( self::class, 'test_debug_mode' ),
		);

		return $tests;
	}

	/**
	 * Checks that the configured log file can be written.
	 *
	 * @return array<string, mixed>
	 */
	public static function test_log_writable(): array {
		$path = GDC_Log_Viewer::get_log_path();
		$dir  = dirname( $path );
		$ok   = is_file( $path ) ? wp_is_writable( $path ) : ( is_dir( $dir ) && wp_is_writable( $dir ) );

		return self::result(
			'gdc_log_writable',
			$ok
				? __( 'The debug log is writable', 'globus-debug-control' )
				: __( 'The debug log cannot be written', 'globus-debug-control' ),
			$ok ? 'good' : 'recommended',
			$ok
				? __( 'WordPress can append debug messages to the log file.', 'globus-debug-control' )
				: __( 'Fix the file or directory permissions, or change the log path in the plugin settings.', 'globus-debug-control' )
		);
	}

	/**
	 * Checks the current log size.
	 *
	 * @return array<string, mixed>
	 */
	public static function test_log_size(): array {
		$path = GDC_Log_Viewer::get_log_path();
		$size = is_file( $path ) ? (int) @filesize( $path ) : 0; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing files report size zero.
		$ok   = $size <= self::LOG_SIZE_WARN;

		return self::result(
			'gdc_log_size',
			$ok
				? __( 'The debug log is a reasonable size', 'globus-debug-control' )
				: __( 'The debug log is larger than 10 MB', 'globus-debug-control' ),
			$ok ? 'good' : 'recommended',
			$ok
				? sprintf(
					/* translators: %s: log file size */
					__( 'The log file is %s.', 'globus-debug-control' ),
					size_format( $size )
				)
				: __( 'Download or clear the log, or lower the rotation limit in the plugin settings.', 'globus-debug-control' )
		);
	}

	/**
	 * Warns when on-screen error display is enabled in production.
	 *
	 * @param string|null $environment Environment type, resolved from WordPress when null.
	 * @return array<string, mixed>
	 */
	public static function test_debug_display( ?string $environment = null ): array {
		$environment = null !== $environment ? $environment : self::environment_type();
		$display_on  = defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY;
		$risky       = $display_on && 'production' === $environment;

		return self::result(
			'gdc_debug_display',
			$risky
				? __( 'PHP errors can be displayed on the production site', 'globus-debug-control' )
				: __( 'PHP error display is safe for this environment', 'globus-debug-control' ),
			$risky ? 'recommended' : 'good',
			$risky
				? __( 'On-screen errors expose file paths and configuration details to visitors. Set WP_DEBUG_DISPLAY to false, or use the plugin display mode to turn it off.', 'globus-debug-control' )
				: __( 'Errors are not shown to visitors, or the site is not running in production.', 'globus-debug-control' )
		);
	}

	/**
	 * Warns when WP_DEBUG stays enabled in production.
	 *
	 * @param string|null $environment Environment type, resolved from WordPress when null.
	 * @return array<string, mixed>
	 */
	public static function test_debug_mode( ?string $environment = null ): array {
		$environment = null !== $environment ? $environment : self::environment_type();
		$debug_on    = defined( 'WP_DEBUG' ) && WP_DEBUG;
		$risky       = $debug_on && 'production' === $environment;

		return self::result(
			'gdc_debug_mode',
			$risky
				? __( 'WP_DEBUG is enabled on the production site', 'globus-debug-control' )
				: __( 'Debug mode matches this environment', 'globus-debug-control' ),
			$risky ? 'recommended' : 'good',
			$risky
				? __( 'Debug mode adds logging overhead and can expose details. Turn WP_DEBUG off when the investigation is finished.', 'globus-debug-control' )
				: __( 'WP_DEBUG is off, or the site is not running in production.', 'globus-debug-control' )
		);
	}

	/**
	 * Returns the current WordPress environment type.
	 *
	 * @return string
	 */
	private static function environment_type(): string {
		if ( function_exists( 'wp_get_environment_type' ) ) {
			return (string) wp_get_environment_type();
		}

		return 'production';
	}

	/**
	 * Builds a Site Health result array.
	 *
	 * @param string $slug        Test slug.
	 * @param string $label       Result label.
	 * @param string $status      good|recommended|critical.
	 * @param string $description Plain-text description.
	 * @return array<string, mixed>
	 */
	private static function result( string $slug, string $label, string $status, string $description ): array {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Debug', 'globus-debug-control' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => array(
				'label' => __( 'Open GLOBUS Debug Control', 'globus-debug-control' ),
				'url'   => GDC_UI::module_url( 'settings' ),
			),
			'test'        => $slug,
		);
	}
}

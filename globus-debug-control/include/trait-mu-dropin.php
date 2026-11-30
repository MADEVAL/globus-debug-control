<?php
/**
 * GLOBUS Debug Control - MU-Plugin Dropin Trait
 *
 * Generates, installs and removes the optional early-loader mu-plugin
 * that intercepts errors before regular plugins are loaded.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait GDC_Mu_Dropin {

	/**
	 * Returns the expected filesystem path of the mu-plugin dropin file.
	 *
	 * @return string Absolute path.
	 */
	private function get_mu_plugin_path(): string {
		$dir = defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : ( WP_CONTENT_DIR . '/mu-plugins' );
		return $dir . '/' . self::MU_FILE;
	}

	// -------------------------------------------------------------------------
	// Filesystem helpers (WP_Filesystem with direct-operation fallback)
	// -------------------------------------------------------------------------

	/**
	 * Returns an initialised WP_Filesystem instance, or null when unavailable.
	 *
	 * @return object|null
	 */
	private function get_wp_filesystem() {
		global $wp_filesystem;

		if ( ! empty( $wp_filesystem ) ) {
			return $wp_filesystem;
		}

		if ( ! function_exists( 'WP_Filesystem' ) && defined( 'ABSPATH' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( function_exists( 'WP_Filesystem' ) && WP_Filesystem() && ! empty( $wp_filesystem ) ) {
			return $wp_filesystem;
		}

		return null;
	}

	/**
	 * Reads a file via WP_Filesystem, falling back to direct file_get_contents.
	 *
	 * @param string $path Absolute path.
	 * @return string|false File contents, or false on failure.
	 */
	private function read_file_contents( string $path ) {
		$fs = $this->get_wp_filesystem();

		if ( null !== $fs && method_exists( $fs, 'get_contents' ) ) {
			$content = $fs->get_contents( $path );
			if ( false !== $content ) {
				return $content;
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Fallback when WP_Filesystem is unavailable (e.g. FTP-only hosts).
		return @file_get_contents( $path );
	}

	/**
	 * Writes a file via WP_Filesystem, falling back to direct file_put_contents.
	 *
	 * @param string $path    Absolute path.
	 * @param string $content File contents.
	 * @return bool True on success.
	 */
	private function write_file_contents( string $path, string $content ): bool {
		$fs = $this->get_wp_filesystem();

		if ( null !== $fs && method_exists( $fs, 'put_contents' ) && $fs->put_contents( $path, $content, FS_CHMOD_FILE ) ) {
			return true;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Fallback when WP_Filesystem is unavailable.
		$result = @file_put_contents( $path, $content );
		if ( false !== $result ) {
			@chmod( $path, FS_CHMOD_FILE ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			return true;
		}
		return false;
	}

	/**
	 * Writes a file atomically (temp file + rename) with a direct-write fallback.
	 *
	 * The mu-plugin file is loaded on every request, so a half-written file
	 * would be a parse error for the whole site.
	 *
	 * @param string $path    Absolute path.
	 * @param string $content File contents.
	 * @return bool True on success.
	 */
	private function write_file_atomic( string $path, string $content ): bool {
		$dir = dirname( $path );

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$tmp = $path . '.gdc-tmp-' . str_replace( '.', '', uniqid( '', true ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Low-level atomic write of the mu-plugin.
		$bytes = @file_put_contents( $tmp, $content );

		if ( false === $bytes ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		@chmod( $tmp, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replacement of the mu-plugin.
		if ( @rename( $tmp, $path ) ) {
			return true;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		@unlink( $tmp );

		return $this->write_file_contents( $path, $content );
	}

	/**
	 * Deletes a file via WP_Filesystem, falling back to direct unlink.
	 *
	 * @param string $path Absolute path.
	 * @return bool True when the file is gone.
	 */
	private function delete_file_path( string $path ): bool {
		$fs = $this->get_wp_filesystem();

		if ( null !== $fs && method_exists( $fs, 'delete' ) && $fs->delete( $path ) ) {
			return ! file_exists( $path );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Fallback when WP_Filesystem is unavailable.
		return @unlink( $path );
	}

	// -------------------------------------------------------------------------
	// Dropin lifecycle
	// -------------------------------------------------------------------------

	/**
	 * Cached dropin-installed state and the file mtime it was computed from.
	 *
	 * @var array{installed: bool, mtime: int|false}|null
	 */
	private static $mu_dropin_cache = null;

	/**
	 * Checks whether the early-loader mu-plugin is installed and owned by this plugin.
	 *
	 * The result is cached per request keyed by file mtime so the settings page
	 * can call this method multiple times without re-reading the file.
	 *
	 * @return bool True when the dropin exists and contains the GLOBUS marker.
	 */
	public function is_mu_dropin_installed(): bool {
		$path = $this->get_mu_plugin_path();

		if ( ! is_file( $path ) ) {
			self::$mu_dropin_cache = array(
				'installed' => false,
				'mtime'     => false,
			);
			return false;
		}

		$mtime = @filemtime( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_filemtime -- Per-request cache key.

		if ( null !== self::$mu_dropin_cache && self::$mu_dropin_cache['mtime'] === $mtime ) {
			return self::$mu_dropin_cache['installed'];
		}

		if ( ! file_exists( $path ) ) {
			self::$mu_dropin_cache = array(
				'installed' => false,
				'mtime'     => $mtime,
			);
			return false;
		}

		$content               = $this->read_file_contents( $path );
		$installed             = false !== $content && false !== strpos( $content, 'GLOBUS Debug Control' );
		self::$mu_dropin_cache = array(
			'installed' => $installed,
			'mtime'     => $mtime,
		);
		return $installed;
	}

	/**
	 * Generates the PHP source code for the early-loader mu-plugin.
	 *
	 * @return string Complete PHP file content.
	 */
	private function generate_mu_content(): string {
		$lines = array(
			'<?php',
			'/**',
			' * GLOBUS Debug Control - Early Loader (mu-plugin)',
			' *',
			' * Sets error_reporting BEFORE regular plugins are loaded,',
			' * intercepting compile-time errors (E_DEPRECATED, E_NOTICE, etc.)',
			' * from third-party plugins loaded earlier in alphabetical order.',
			' *',
			' * Auto-generated by GLOBUS Debug Control v' . self::VERSION . '. Do not edit manually.',
			' */',
			'if ( ! defined( \'ABSPATH\' ) ) { exit; }',
			'',
			'$gdc_opts = get_option( \'globus_debug_control_options\', [] );',
			'',
			'// Migrate from legacy option key.',
			'if ( empty( $gdc_opts ) ) {',
			"\t" . '$gdc_legacy = get_option( \'gdc_options\', [] );',
			"\t" . 'if ( ! empty( $gdc_legacy ) ) {',
			"\t\t" . 'update_option( \'globus_debug_control_options\', $gdc_legacy );',
			"\t\t" . 'delete_option( \'gdc_options\' );',
			"\t\t" . '$gdc_opts = $gdc_legacy;',
			"\t" . '}',
			'}',
			'',
			'if ( empty( $gdc_opts ) || empty( $gdc_opts[\'enabled\'] ) ) {',
			"\treturn;",
			'}',
			'',
			'if ( ! defined( \'WP_DEBUG\' ) || ! WP_DEBUG ) {',
			"\treturn;",
			'}',
			'',
			'// Disable logging early, including direct error_log() calls.',
			'if ( empty( $gdc_opts[\'log_enabled\'] ) ) {',
			"\t" . 'ini_set( \'log_errors\', \'0\' );',
			"\t" . 'ini_set( \'error_log\', DIRECTORY_SEPARATOR === \'\\\\\' ? \'NUL\' : \'/dev/null\' );',
			"} else {\n" .
				"\t" . '$gdc_log_path = isset( $gdc_opts[\'log_path\'] ) ? trim( (string) $gdc_opts[\'log_path\'] ) : \'\';' . "\n" .
				"\t" . 'if ( \'\' !== $gdc_log_path && \'/\' !== $gdc_log_path[0] && ! preg_match( \'/^[a-zA-Z]:[\\\\\\\\\\/]/\', $gdc_log_path ) ) {' . "\n" .
				"\t\t" . '$gdc_log_path = WP_CONTENT_DIR . \'/\' . ltrim( $gdc_log_path, \'/\' );' . "\n" .
				"\t" . '}' . "\n" .
				"\t" . '$gdc_log_norm = str_replace( \'\\\\\', \'/\', (string) $gdc_log_path );' . "\n" .
				"\t" . '$gdc_content    = rtrim( str_replace( \'\\\\\', \'/\', WP_CONTENT_DIR ), \'/\' );' . "\n" .
				"\t" . '$gdc_log_final  = rtrim( $gdc_content . \'/debug.log\', \'/\' );' . "\n" .
				"\t" . 'if (\'\' !== $gdc_log_norm && false === strpos( $gdc_log_norm, \'..\' ) && preg_match( \'/\\.log$/i\', $gdc_log_norm ) && 0 === stripos( $gdc_log_norm, $gdc_content . \'/\' ) ) {' . "\n" .
				"\t\t" . '$gdc_log_final = $gdc_log_norm;' . "\n" .
				"\t" . '}' . "\n" .
				"\t" . 'ini_set( \'log_errors\', \'1\' );' . "\n" .
				"\t" . 'ini_set( \'error_log\', $gdc_log_final );' . "\n" .
				'}',
			'',
			'$gdc_display = isset( $gdc_opts[\'display_errors_mode\'] ) ? $gdc_opts[\'display_errors_mode\'] : \'inherit\';',
			'if ( \'on\' === $gdc_display ) {',
			"\t" . 'ini_set( \'display_errors\', \'1\' );',
			'} elseif ( \'off\' === $gdc_display ) {',
			"\t" . 'ini_set( \'display_errors\', \'0\' );',
			'} else {',
			"\t" . 'ini_set( \'display_errors\', ( defined( \'WP_DEBUG_DISPLAY\' ) && WP_DEBUG_DISPLAY ) ? \'1\' : \'0\' );',
			'}',
			'',
			'$gdc_mask = 0;',
			'',
			'if ( ! empty( $gdc_opts[\'suppress_deprecated\'] ) ) {',
			"\t" . '$gdc_mask |= E_DEPRECATED | E_USER_DEPRECATED;',
			'}',
			'if ( ! empty( $gdc_opts[\'suppress_notices\'] ) ) {',
			"\t" . '$gdc_mask |= E_NOTICE | E_USER_NOTICE;',
			'}',
			'if ( ! empty( $gdc_opts[\'suppress_warnings\'] ) ) {',
			"\t" . '$gdc_mask |= E_WARNING | E_USER_WARNING;',
			'}',
			'if ( ! empty( $gdc_opts[\'suppress_strict\'] ) && version_compare( PHP_VERSION, \'8.0.0\', \'<\' ) && defined( \'E_STRICT\' ) ) {',
			"\t" . '$gdc_mask |= E_STRICT;',
			'}',
			'',
			'if ( $gdc_mask > 0 ) {',
			"\t" . 'error_reporting( E_ALL & ~$gdc_mask );',
			'}',
			'',
			'// Prevent wp_debug_mode() from overriding our settings if called again.',
			'add_filter( \'enable_wp_debug_mode_checks\', \'__return_false\', 1 );',
			'',
			'// Record the last fatal error for the admin dashboard.',
			'register_shutdown_function( function () {',
			"\t" . '$e = error_get_last();',
			"\t" . 'if ( ! is_array( $e ) || empty( $e[\'type\'] ) ) {',
			"\t\t" . 'return;',
			"\t" . '}',
			"\t" . 'if ( ! in_array( (int) $e[\'type\'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR ), true ) ) {',
			"\t\t" . 'return;',
			"\t" . '}',
			"\t" . 'update_option( \'gdc_last_fatal\', array( \'ts\' => time(), \'message\' => (string) $e[\'message\'], \'file\' => isset( $e[\'file\'] ) ? (string) $e[\'file\'] : \'\', \'line\' => isset( $e[\'line\'] ) ? (int) $e[\'line\'] : 0 ), false );',
			'} );',
		);
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Writes the early-loader mu-plugin to the mu-plugins directory.
	 *
	 * Aborts without changes if a foreign file already exists at the target path.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function install_mu_dropin(): bool {
		$path = $this->get_mu_plugin_path();
		$dir  = dirname( $path );

		if ( file_exists( $path ) ) {
			$existing = $this->read_file_contents( $path );
			if ( false !== $existing && false === strpos( $existing, 'GLOBUS Debug Control' ) ) {
				return false;
			}
		}

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$written = $this->write_file_atomic( $path, $this->generate_mu_content() );

		if ( $written ) {
			update_option( self::MU_VERSION_OPT, self::VERSION, false );
		}

		return $written;
	}

	/**
	 * Re-generates the dropin automatically after a plugin update.
	 *
	 * Runs once per version change; no user action required. When the dropin
	 * option is enabled but the file is missing or stale, the file is restored
	 * too.
	 */
	public function maybe_upgrade_mu_dropin(): void {
		$opts      = $this->get_options();
		$installed = $this->is_mu_dropin_installed();
		$path      = $this->get_mu_plugin_path();
		$stored    = (string) get_option( self::MU_VERSION_OPT, '' );

		if ( empty( $opts['install_mu_dropin'] ) ) {
			if ( $installed ) {
				$this->remove_mu_dropin();
			} elseif ( '' !== $stored ) {
				delete_option( self::MU_VERSION_OPT );
			}
			return;
		}

		$current  = $installed ? $this->read_file_contents( $path ) : '';
		$expected = $this->generate_mu_content();

		if ( $installed && self::VERSION === $stored && $current === $expected ) {
			return;
		}

		if ( ! $this->install_mu_dropin() ) {
			// A foreign file or a read-only directory blocks the dropin. Reflect
			// reality in the option so the settings screen cannot lie about it.
			$opts['install_mu_dropin'] = 0;
			update_option( self::OPT, $opts, false );
			$this->get_options( true );
		}
	}

	/**
	 * Regenerates the dropin right after the upgrader finishes.
	 */
	public function on_upgrader_process_complete(): void {
		$this->maybe_upgrade_mu_dropin();
	}

	/**
	 * Removes the early-loader mu-plugin if it is owned by this plugin.
	 *
	 * @return bool True when the file is absent (never existed or successfully removed).
	 */
	public function remove_mu_dropin(): bool {
		$path = $this->get_mu_plugin_path();
		if ( ! file_exists( $path ) ) {
			delete_option( self::MU_VERSION_OPT );
			return true;
		}

		$content = $this->read_file_contents( $path );
		if ( false === $content || false === strpos( $content, 'GLOBUS Debug Control' ) ) {
			return false;
		}

		$removed = $this->delete_file_path( $path );

		if ( $removed ) {
			delete_option( self::MU_VERSION_OPT );
		}

		return $removed;
	}

	/**
	 * Fires on plugin deactivation and removes the mu-plugin dropin.
	 */
	public function on_deactivation() {
		$this->remove_mu_dropin();
	}
}

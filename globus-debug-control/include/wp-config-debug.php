<?php
/**
 * GLOBUS Debug Control - WP-Config Debug
 *
 * Reads and writes WP_DEBUG-related constants in the active wp-config.php file.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and modifies WP_DEBUG constants in wp-config.php.
 *
 * @package GlobusDebugControl
 */
final class GDC_WpConfig_Debug {

	private const NONCE_ACTION   = 'gdc_wp_config_debug';
	private const QUICK_NONCE    = 'gdc_quick_debug_enable';
	private const RESTORE_NONCE  = 'gdc_wp_config_restore';
	private const BACKUP_DIRNAME = 'gdc-backups';

	private const CONSTANTS = array(
		'WP_DEBUG'                       => array(
			'type'  => 'bool',
			'label' => 'WP_DEBUG',
		),
		'WP_DEBUG_LOG'                   => array(
			'type'  => 'bool_or_string',
			'label' => 'WP_DEBUG_LOG',
		),
		'WP_DEBUG_DISPLAY'               => array(
			'type'  => 'bool',
			'label' => 'WP_DEBUG_DISPLAY',
		),
		'SCRIPT_DEBUG'                   => array(
			'type'  => 'bool',
			'label' => 'SCRIPT_DEBUG',
		),
		'SAVEQUERIES'                    => array(
			'type'  => 'bool',
			'label' => 'SAVEQUERIES',
		),
		'WP_DISABLE_FATAL_ERROR_HANDLER' => array(
			'type'  => 'bool',
			'label' => 'WP_DISABLE_FATAL_ERROR_HANDLER',
			'hint'  => 'fatal_handler',
		),
		'DISALLOW_FILE_EDIT'             => array(
			'type'  => 'bool',
			'label' => 'DISALLOW_FILE_EDIT',
			'hint'  => 'file_edit',
		),
		'DISALLOW_FILE_MODS'             => array(
			'type'  => 'bool',
			'label' => 'DISALLOW_FILE_MODS',
			'hint'  => 'file_mods',
		),
	);

	/**
	 * Locates the active wp-config.php file.
	 *
	 * @return string Absolute path to the file, or empty string if not found.
	 */
	public static function find_wp_config(): string {
		$path = ABSPATH . 'wp-config.php';

		if ( file_exists( $path ) ) {
			return $path;
		}

		$parent = dirname( ABSPATH ) . '/wp-config.php';

		if ( file_exists( $parent ) && ! file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			return $parent;
		}

		return '';
	}

	/**
	 * Returns the translated help text for a constant hint key.
	 *
	 * @param string $key Hint key from the CONSTANTS map.
	 * @return string Translated hint, or an empty string.
	 */
	private static function hint_text( string $key ): string {
		switch ( $key ) {
			case 'fatal_handler':
				return __( 'Stops core from showing the recovery-mode screen after a fatal error.', 'globus-debug-control' );
			case 'file_edit':
				return __( 'Removes the plugin and theme file editor from the admin menu.', 'globus-debug-control' );
			case 'file_mods':
				return __( 'Blocks plugin and theme installs, updates and deletions. Keep it off if you update from the admin.', 'globus-debug-control' );
		}

		return '';
	}

	/**
	 * Parses WP_DEBUG-related define() calls from the given config file.
	 *
	 * @param string $config_path Absolute path to wp-config.php.
	 * @return array<string, array<string, mixed>> Keyed by constant name.
	 */
	public static function read_constants( string $config_path ): array {
		if ( ! file_exists( $config_path ) ) {
			return array();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = @file_get_contents( $config_path );

		if ( false === $content ) {
			return array();
		}

		$active = self::strip_php_comments( $content );

		$result = array();

		foreach ( self::CONSTANTS as $name => $meta ) {
			$pattern = '/(?<![A-Za-z0-9_])define\s*\(\s*([\'"])' . preg_quote( $name, '/' ) . '\1\s*,\s*(.+?)\s*\)\s*;/s';

			if ( preg_match( $pattern, $active, $m ) ) {
				$raw             = trim( $m[2] );
				$result[ $name ] = array(
					'defined' => true,
					'raw'     => $raw,
					'value'   => self::parse_raw_value( $raw ),
					'label'   => $meta['label'],
					'type'    => $meta['type'],
					'hint'    => self::hint_text( (string) ( $meta['hint'] ?? '' ) ),
				);
			} else {
				$result[ $name ] = array(
					'defined' => false,
					'raw'     => '',
					'value'   => null,
					'label'   => $meta['label'],
					'type'    => $meta['type'],
					'hint'    => self::hint_text( (string) ( $meta['hint'] ?? '' ) ),
				);
			}
		}

		return $result;
	}

	/**
	 * Removes PHP comments while keeping string literals intact.
	 *
	 * Unlike a plain regex, this walks the source so a "//" or "/*" inside a
	 * quoted string (URLs, paths, regexes) is not treated as a comment.
	 *
	 * @param string $code Raw PHP source.
	 * @return string Source without comments.
	 */
	private static function strip_php_comments( string $code ): string {
		$out   = '';
		$len   = strlen( $code );
		$quote = null;
		$i     = 0;

		while ( $i < $len ) {
			$char = $code[ $i ];
			$next = $i + 1 < $len ? $code[ $i + 1 ] : '';

			if ( null !== $quote ) {
				$out .= $char;

				if ( '\\' === $char && '' !== $next ) {
					$out .= $next;
					$i   += 2;
					continue;
				}

				if ( $char === $quote ) {
					$quote = null;
				}

				++$i;
				continue;
			}

			if ( '"' === $char || "'" === $char ) {
				$quote = $char;
				$out  .= $char;
				++$i;
				continue;
			}

			if ( '/' === $char && '/' === $next ) {
				while ( $i < $len && "\n" !== $code[ $i ] ) {
					++$i;
				}
				continue;
			}

			if ( '#' === $char ) {
				while ( $i < $len && "\n" !== $code[ $i ] ) {
					++$i;
				}
				continue;
			}

			if ( '/' === $char && '*' === $next ) {
				$i += 2;
				while ( $i < $len && ! ( '*' === $code[ $i ] && $i + 1 < $len && '/' === $code[ $i + 1 ] ) ) {
					++$i;
				}
				$i += 2;
				continue;
			}

			$out .= $char;
			++$i;
		}

		return $out;
	}

	/**
	 * Returns true when an admin form field is checked.
	 *
	 * Checkboxes render value="1" (GDC_UI::switch_control), while API callers
	 * and older clients may send "true"; both are accepted.
	 *
	 * @param mixed $value Raw field value.
	 * @return bool
	 */
	public static function is_field_checked( $value ): bool {
		if ( true === $value ) {
			return true;
		}

		if ( is_int( $value ) ) {
			return 1 === $value;
		}

		if ( ! is_string( $value ) ) {
			return false;
		}

		return in_array( strtolower( trim( $value ) ), array( '1', 'true', 'on', 'yes' ), true );
	}

	/**
	 * Updates or inserts a define() call in wp-config.php.
	 *
	 * @param string $config_path   Absolute path to wp-config.php.
	 * @param string $name          Constant name to set.
	 * @param string $new_raw_value Raw PHP value string (e.g. "true", "'some/path'").
	 * @return bool True on success.
	 */
	public static function set_constant( string $config_path, string $name, string $new_raw_value ): bool {
		if ( ! array_key_exists( $name, self::CONSTANTS ) ) {
			return false;
		}

		if ( ! file_exists( $config_path ) || ! wp_is_writable( $config_path ) ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = @file_get_contents( $config_path );

		if ( false === $content ) {
			return false;
		}

		$new_line_body     = "define( '" . $name . "', " . $new_raw_value . ' );';
		$define_pattern    = '/(?<![A-Za-z0-9_])define\s*\(\s*([\'"])' . preg_quote( $name, '/' ) . '\1\s*,\s*.+?\s*\)\s*;/';
		$define_pattern_s  = $define_pattern . 's';
		$define_start      = '/(?<![A-Za-z0-9_])define\s*\(\s*([\'"])' . preg_quote( $name, '/' ) . '\1\s*,/';
		$define_start_bare = '/(?<![A-Za-z0-9_])define\s*\(\s*$/';
		$lines             = explode( "\n", $content );
		$in_block          = false;
		$replaced          = false;
		$out               = array();
		$multi             = array();

		foreach ( $lines as $line ) {
			// A define() that spans several lines is collected until the closing
			// ");" and then replaced as a whole. Matching line by line used to
			// append a second define(), leaving the old value in effect.
			if ( ! empty( $multi ) ) {
				$multi[] = $line;
				$block   = implode( "\n", $multi );

				if ( preg_match( $define_pattern_s, $block ) ) {
					$out[]    = (string) preg_replace_callback(
						$define_pattern_s,
						static function () use ( $new_line_body ) {
							return $new_line_body;
						},
						$block,
						1
					);
					$replaced = true;
					$multi    = array();
				} elseif ( preg_match( '/\)\s*;/', $block ) ) {
					// A multiline define() for another constant: keep it as is.
					foreach ( $multi as $multi_line ) {
						$out[] = $multi_line;
					}
					$multi = array();
				}

				continue;
			}

			if ( $in_block ) {
				$out[] = $line;
				if ( strpos( $line, '*/' ) !== false ) {
					$in_block = false;
				}
				continue;
			}

			$open  = strpos( $line, '/*' );
			$close = strpos( $line, '*/' );
			if ( false !== $open && ( false === $close || $close < $open ) ) {
				$in_block = true;
				$out[]    = $line;
				continue;
			}

			$trimmed = ltrim( $line );
			if ( substr( $trimmed, 0, 2 ) === '//' || substr( $trimmed, 0, 1 ) === '#' ) {
				$out[] = $line;
				continue;
			}

			if ( ! $replaced && preg_match( $define_pattern, $line ) ) {
				// Replace only the define() call so inline conditionals keep
				// their surrounding code: `if ( ... ) { define( ... ); }`.
				$out[]    = (string) preg_replace_callback(
					$define_pattern,
					static function () use ( $new_line_body ) {
						return $new_line_body;
					},
					$line,
					1
				);
				$replaced = true;
				continue;
			}

			if ( ! $replaced && ( preg_match( $define_start, $line ) || preg_match( $define_start_bare, $line ) ) ) {
				$multi = array( $line );
				continue;
			}

			$out[] = $line;
		}

		// Unterminated define(): keep the original source untouched.
		if ( ! empty( $multi ) ) {
			foreach ( $multi as $line ) {
				$out[] = $line;
			}
		}

		$output = implode( "\n", $out );

		if ( ! $replaced ) {
			$stop = "/* That's all, stop editing!";
			$absp = '/** Absolute path to the WordPress directory.';

			if ( strpos( $output, $stop ) !== false ) {
				$output = str_replace( $stop, $new_line_body . "\n" . $stop, $output );
			} elseif ( strpos( $output, $absp ) !== false ) {
				$output = str_replace( $absp, $new_line_body . "\n" . $absp, $output );
			} else {
				$output .= "\n" . $new_line_body;
			}
		}

		$written = self::write_file_atomic( $config_path, $output );

		if ( $written ) {
			clearstatcache( true, $config_path );

			if ( function_exists( 'wp_opcache_invalidate' ) ) {
				wp_opcache_invalidate( $config_path, true );
			} elseif ( function_exists( 'opcache_invalidate' ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- OPcache may be restricted per directory.
				@opcache_invalidate( $config_path, true );
			}
		}

		return $written;
	}

	/**
	 * Writes a file atomically (temp file + rename) so a concurrent request
	 * never loads a half-written wp-config.php.
	 *
	 * @param string $path    Absolute path.
	 * @param string $content File contents.
	 * @return bool True on success.
	 */
	private static function write_file_atomic( string $path, string $content ): bool {
		$tmp = $path . '.gdc-tmp-' . str_replace( '.', '', uniqid( '', true ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Low-level atomic write of wp-config.php.
		$bytes = @file_put_contents( $tmp, $content );

		if ( false === $bytes ) {
			return false;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		@chmod( $tmp, defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644 );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic replacement of wp-config.php.
		if ( @rename( $tmp, $path ) ) {
			return true;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		@unlink( $tmp );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Fallback when rename() is unavailable.
		return false !== @file_put_contents( $path, $content );
	}

	/**
	 * Creates a unique timestamped backup copy of wp-config.php before a write.
	 *
	 * The suffix includes microseconds so two saves inside the same second
	 * never share (and silently overwrite) one backup. Copies live in
	 * wp-content/gdc-backups, never in the web root: a wp-config.php.gdc-backup-*
	 * file next to wp-config.php is often served as plain text and would leak
	 * database credentials.
	 *
	 * @param string $config_path Absolute path to wp-config.php.
	 * @return string Backup path, or empty string when no backup was created.
	 */
	public static function backup_wp_config( string $config_path ): string {
		if ( '' === $config_path || ! is_file( $config_path ) ) {
			return '';
		}

		$dir = self::backup_dir();

		if ( '' === $dir ) {
			return '';
		}

		$micro   = (int) round( fmod( microtime( true ), 1 ) * 1000000 );
		$suffix  = gmdate( 'Ymd-His' ) . '-' . sprintf( '%06d', $micro );
		$backup  = $dir . '/' . basename( $config_path ) . '.gdc-backup-' . $suffix;
		$counter = 0;

		while ( file_exists( $backup ) && $counter < 100 ) {
			++$counter;
			$backup = $dir . '/' . basename( $config_path ) . '.gdc-backup-' . $suffix . '-' . $counter;
		}

		if ( file_exists( $backup ) ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_copy -- Backup copy of wp-config.php before modification.
		return @copy( $config_path, $backup ) ? $backup : '';
	}

	/**
	 * Returns the protected directory that stores wp-config.php backups.
	 *
	 * @return string Directory path, or an empty string when it cannot be created.
	 */
	public static function backup_dir(): string {
		if ( ! defined( 'WP_CONTENT_DIR' ) || '' === (string) WP_CONTENT_DIR ) {
			return '';
		}

		$dir = rtrim( (string) WP_CONTENT_DIR, '/\\' ) . '/' . self::BACKUP_DIRNAME;

		if ( ! is_dir( $dir ) ) {
			if ( function_exists( 'wp_mkdir_p' ) ) {
				wp_mkdir_p( $dir );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Fallback when WP filesystem helpers are unavailable.
				@mkdir( $dir, 0755, true );
			}
		}

		if ( ! is_dir( $dir ) ) {
			return '';
		}

		self::protect_backup_dir( $dir );

		return $dir;
	}

	/**
	 * Adds deny rules and empty index files to the backup directory.
	 *
	 * The .htaccess guard is advisory: servers that ignore it still never
	 * execute the copies, and the random-ish suffix keeps them out of indexes.
	 *
	 * @param string $dir Backup directory.
	 */
	private static function protect_backup_dir( string $dir ): void {
		$htaccess = $dir . '/.htaccess';

		if ( ! file_exists( $htaccess ) ) {
			$rules = "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n";

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Guard file in a plugin-owned directory.
			@file_put_contents( $htaccess, $rules );
		}

		$guards = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'index.html' => '',
		);

		foreach ( $guards as $name => $contents ) {
			$path = $dir . '/' . $name;

			if ( ! file_exists( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Guard file in a plugin-owned directory.
				@file_put_contents( $path, $contents );
			}
		}
	}

	/**
	 * Returns true when a raw define() value is a quoted string literal.
	 *
	 * @param string $raw Raw value from wp-config.php.
	 * @return bool
	 */
	private static function raw_is_string( string $raw ): bool {
		$raw = trim( $raw );

		if ( strlen( $raw ) < 2 ) {
			return false;
		}

		$first = $raw[0];
		$last  = substr( $raw, -1 );

		return ( "'" === $first && "'" === $last ) || ( '"' === $first && '"' === $last );
	}

	/**
	 * Restores wp-config.php from a backup after a failed write.
	 *
	 * @param string $config_path Absolute path to wp-config.php.
	 * @param string $backup_path Backup created before the write.
	 * @return bool True when the backup was restored.
	 */
	public static function restore_backup( string $config_path, string $backup_path ): bool {
		if ( '' === $backup_path || ! file_exists( $backup_path ) ) {
			return false;
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_copy -- Rollback of wp-config.php.
		$restored = @copy( $backup_path, $config_path );

		if ( $restored ) {
			clearstatcache( true, $config_path );

			if ( function_exists( 'wp_opcache_invalidate' ) ) {
				wp_opcache_invalidate( $config_path, true );
			} elseif ( function_exists( 'opcache_invalidate' ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- OPcache may be restricted per directory.
				@opcache_invalidate( $config_path, true );
			}
		}

		return $restored;
	}

	/**
	 * Returns readable wp-config.php backups, newest first.
	 *
	 * @param string $config_path Absolute path to wp-config.php.
	 * @return array<int, array{path: string, name: string, time: int, size: int}>
	 */
	public static function get_backups( string $config_path ): array {
		$items = array();

		foreach ( self::backup_paths( $config_path ) as $path ) {
			if ( ! is_file( $path ) || ! is_readable( $path ) ) {
				continue;
			}

			$items[] = array(
				'path' => $path,
				'name' => basename( $path ),
				'time' => (int) @filemtime( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing files are filtered above.
				'size' => (int) @filesize( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing files are filtered above.
			);
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				if ( $a['time'] === $b['time'] ) {
					return strcmp( $b['name'], $a['name'] );
				}

				return $b['time'] <=> $a['time'];
			}
		);

		return $items;
	}

	/**
	 * Keeps only the newest N wp-config.php backups.
	 *
	 * Legacy copies written next to wp-config.php (older plugin versions) are
	 * moved into the protected directory first, so they stop being web-readable.
	 *
	 * @param string $config_path Absolute path to wp-config.php.
	 * @param int    $keep        Number of backups to keep.
	 */
	public static function prune_backups( string $config_path, int $keep = 5 ): void {
		$keep    = max( 0, $keep );
		$backups = self::backup_paths( $config_path );

		if ( count( $backups ) <= $keep ) {
			return;
		}

		usort(
			$backups,
			static function ( string $a, string $b ): int {
				return strcmp( $b, $a );
			}
		);

		foreach ( array_slice( $backups, $keep ) as $stale ) {
			wp_delete_file( $stale );
		}
	}

	/**
	 * Returns every known backup path, newest directory first.
	 *
	 * @param string $config_path Absolute path to wp-config.php.
	 * @return string[]
	 */
	private static function backup_paths( string $config_path ): array {
		self::migrate_legacy_backups( $config_path );

		$paths = array();
		$dir   = self::backup_dir();

		if ( '' !== $dir ) {
			$found = glob( $dir . '/' . basename( $config_path ) . '.gdc-backup-*' );
			$paths = is_array( $found ) ? $found : array();
		}

		$legacy = glob( $config_path . '.gdc-backup-*' );
		$legacy = is_array( $legacy ) ? $legacy : array();

		return array_values( array_unique( array_merge( $paths, $legacy ) ) );
	}

	/**
	 * Moves backups from the web root into the protected directory.
	 *
	 * @param string $config_path Absolute path to wp-config.php.
	 */
	private static function migrate_legacy_backups( string $config_path ): void {
		$legacy = glob( $config_path . '.gdc-backup-*' );

		if ( ! is_array( $legacy ) || empty( $legacy ) ) {
			return;
		}

		$dir = self::backup_dir();

		if ( '' === $dir ) {
			return;
		}

		foreach ( $legacy as $file ) {
			if ( ! is_file( $file ) ) {
				continue;
			}

			$target = $dir . '/' . basename( $file );

			if ( file_exists( $target ) ) {
				wp_delete_file( $file );
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Moving a plugin-owned backup out of the web root.
			if ( @rename( $file, $target ) ) {
				continue;
			}

			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_copy -- Cross-device fallback for the move above.
			if ( @copy( $file, $target ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Parses a raw define() value string.
	 *
	 * Returns true/false for boolean literals and the unquoted string for
	 * quoted literals (for example a WP_DEBUG_LOG path).
	 *
	 * @param string $raw Raw value from source (e.g. "true", "1", "false", "'/path'").
	 * @return bool|string Parsed value.
	 */
	public static function parse_raw_value( string $raw ) {
		$trim  = trim( $raw );
		$lower = strtolower( $trim );

		if ( 'true' === $lower || '1' === $lower ) {
			return true;
		}

		if ( 'false' === $lower || '0' === $lower || 'null' === $lower ) {
			return false;
		}

		if ( strlen( $trim ) >= 2 ) {
			$first = $trim[0];
			$last  = substr( $trim, -1 );

			if ( ( "'" === $first && "'" === $last ) || ( '"' === $first && '"' === $last ) ) {
				return stripcslashes( substr( $trim, 1, -1 ) );
			}
		}

		return false;
	}

	/**
	 * Handles the settings form POST, validates the nonce, and saves constants.
	 */
	public static function handle_action(): void {
		if ( ! isset( $_POST['gdc_wpcfg_save'] ) ) {
			return;
		}

		check_admin_referer( self::NONCE_ACTION );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			return;
		}

		$config_path = self::find_wp_config();

		if ( empty( $config_path ) || ! wp_is_writable( $config_path ) ) {
			wp_safe_redirect(
				GDC_UI::module_url(
					'wpcfg',
					array( 'gdc_cfg_error' => 'nowrite' )
				)
			);
			exit;
		}

		$fields = isset( $_POST['gdc_wpcfg'] ) && is_array( $_POST['gdc_wpcfg'] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST['gdc_wpcfg'] ) )
			: array();

		$current_constants = self::read_constants( $config_path );
		$pending           = array();

		foreach ( self::CONSTANTS as $name => $meta ) {
			$is_checked = isset( $fields[ $name ] ) && self::is_field_checked( $fields[ $name ] );
			$is_defined = ! empty( $current_constants[ $name ]['defined'] );

			if ( ! $is_checked && ! $is_defined ) {
				continue;
			}

			$current_raw = $is_defined ? trim( (string) $current_constants[ $name ]['raw'] ) : '';

			if ( 'WP_DEBUG_LOG' === $name && $is_checked && isset( $fields['WP_DEBUG_LOG_value'] ) ) {
				$str = sanitize_text_field( wp_unslash( $fields['WP_DEBUG_LOG_value'] ) );
				if ( '' !== $str ) {
					$candidate = "'" . addslashes( $str ) . "'";

					if ( $is_defined && $current_raw === $candidate ) {
						continue;
					}

					$pending[ $name ] = $candidate;
					continue;
				}
			}

			// Keep an existing custom WP_DEBUG_LOG path when the field is left
			// empty instead of flattening it to `true`.
			if ( 'WP_DEBUG_LOG' === $name && $is_checked && self::raw_is_string( $current_raw ) ) {
				if ( $is_defined ) {
					continue;
				}

				$pending[ $name ] = $current_raw;
				continue;
			}

			$raw = $is_checked ? 'true' : 'false';

			if ( $is_defined && $current_raw === $raw ) {
				continue;
			}

			$pending[ $name ] = $raw;
		}

		if ( empty( $pending ) ) {
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'          => 'globus-debug-control',
						'tab'           => 'wpcfg',
						'gdc_cfg_saved' => '1',
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		// Keep a timestamped backup copy before writing so the whole batch can
		// be rolled back if a later write fails.
		$backup = self::backup_wp_config( $config_path );

		if ( '' === $backup ) {
			wp_safe_redirect( GDC_UI::module_url( 'wpcfg', array( 'gdc_cfg_error' => 'backup' ) ) );
			exit;
		}

		foreach ( $pending as $name => $raw_value ) {
			if ( self::set_constant( $config_path, $name, $raw_value ) ) {
				continue;
			}

			self::restore_backup( $config_path, $backup );
			wp_safe_redirect( GDC_UI::module_url( 'wpcfg', array( 'gdc_cfg_error' => 'write' ) ) );
			exit;
		}

		self::prune_backups( $config_path );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => 'globus-debug-control',
					'tab'           => 'wpcfg',
					'gdc_cfg_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Returns true when PHP currently reports errors, i.e. WP_DEBUG is on.
	 *
	 * @return bool
	 */
	public static function is_wp_debug_on(): bool {
		$on = defined( 'WP_DEBUG' ) && WP_DEBUG;

		return (bool) apply_filters( 'gdc_wp_debug_on', $on );
	}

	/**
	 * Returns the raw WP_DEBUG_LOG value, or null when the constant is absent.
	 *
	 * @return bool|string|null
	 */
	public static function get_wp_debug_log_value() {
		return defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : null;
	}

	/**
	 * Returns true when WP_DEBUG_LOG points at a file (true or a path).
	 *
	 * Filterable so runtime checks (and tests) can reflect a value defined
	 * outside this process.
	 *
	 * @return bool
	 */
	public static function is_wp_debug_log_on(): bool {
		$value = self::get_wp_debug_log_value();
		$on    = true === $value || 1 === $value || ( is_string( $value ) && '' !== $value );

		return (bool) apply_filters( 'gdc_wp_debug_log_on', $on, $value );
	}

	/**
	 * Enables WP_DEBUG and WP_DEBUG_LOG in wp-config.php.
	 *
	 * Shared by the admin one-click action and the MCP ability. Creates a
	 * timestamped backup first, preserves an existing custom WP_DEBUG_LOG
	 * path, and turns WP_DEBUG_DISPLAY off only on the initial switch.
	 *
	 * @return array<string,mixed>|\WP_Error
	 */
	public static function enable_debug_logging() {
		$config_path = self::find_wp_config();

		if ( '' === $config_path || ! wp_is_writable( $config_path ) ) {
			return new \WP_Error( 'gdc_wp_config_not_writable', __( 'wp-config.php is missing or not writable.', 'globus-debug-control' ) );
		}

		$was_debug_on = self::is_wp_debug_on();
		$log_was_on   = self::is_wp_debug_log_on();
		$backup       = self::backup_wp_config( $config_path );
		$updated      = array();

		if ( '' === $backup ) {
			return new \WP_Error( 'gdc_wp_config_backup_failed', __( 'Could not create a wp-config.php backup. No changes were written.', 'globus-debug-control' ) );
		}

		if ( ! self::set_constant( $config_path, 'WP_DEBUG', 'true' ) ) {
			self::restore_backup( $config_path, $backup );

			return new \WP_Error( 'gdc_wp_config_write_failed', __( 'Could not update WP_DEBUG in wp-config.php.', 'globus-debug-control' ) );
		}
		$updated['WP_DEBUG'] = true;

		if ( ! $log_was_on ) {
			if ( ! self::set_constant( $config_path, 'WP_DEBUG_LOG', 'true' ) ) {
				self::restore_backup( $config_path, $backup );

				return new \WP_Error( 'gdc_wp_config_write_failed', __( 'Could not update WP_DEBUG_LOG in wp-config.php.', 'globus-debug-control' ) );
			}
			$updated['WP_DEBUG_LOG'] = true;
		}

		// Only hide on-screen errors on the initial switch. Do not overwrite an
		// explicit WP_DEBUG_DISPLAY choice the user already made.
		if ( ! $was_debug_on ) {
			if ( ! self::set_constant( $config_path, 'WP_DEBUG_DISPLAY', 'false' ) ) {
				self::restore_backup( $config_path, $backup );

				return new \WP_Error( 'gdc_wp_config_write_failed', __( 'Could not update WP_DEBUG_DISPLAY in wp-config.php.', 'globus-debug-control' ) );
			}
			$updated['WP_DEBUG_DISPLAY'] = false;
		}

		self::prune_backups( $config_path );

		return array(
			'path'      => $config_path,
			'backup'    => $backup,
			'updated'   => $updated,
			'constants' => self::read_constants( $config_path ),
		);
	}

	/**
	 * Handles the one-click "enable debug logging" form.
	 */
	public static function handle_quick_enable_action(): void {
		if ( ! isset( $_POST['gdc_quick_debug'] ) ) {
			return;
		}

		check_admin_referer( self::QUICK_NONCE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			return;
		}

		$return_tab = isset( $_POST['gdc_return_tab'] ) ? sanitize_key( wp_unslash( $_POST['gdc_return_tab'] ) ) : 'wpcfg';
		if ( ! in_array( $return_tab, array( 'settings', 'wpcfg', 'log', 'overview' ), true ) ) {
			$return_tab = 'wpcfg';
		}

		$result = self::enable_debug_logging();

		$args = array();

		if ( is_wp_error( $result ) ) {
			$code                  = $result->get_error_code();
			$args['gdc_cfg_error'] = 'gdc_wp_config_not_writable' === $code ? 'nowrite' : ( 'gdc_wp_config_backup_failed' === $code ? 'backup' : 'write' );
		} else {
			$args['gdc_debug_enabled'] = '1';
		}

		wp_safe_redirect( GDC_UI::module_url( $return_tab, $args ) );
		exit;
	}

	/**
	 * Handles the "restore backup" form submission.
	 *
	 * Only files that are already on the backup list can be restored, so the
	 * posted path cannot be used to copy an arbitrary file over wp-config.php.
	 */
	public static function handle_restore_action(): void {
		if ( ! isset( $_POST['gdc_restore_backup'] ) ) {
			return;
		}

		check_admin_referer( self::RESTORE_NONCE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			return;
		}

		$config_path = self::find_wp_config();

		if ( '' === $config_path || ! wp_is_writable( $config_path ) ) {
			wp_safe_redirect( GDC_UI::module_url( 'wpcfg', array( 'gdc_cfg_error' => 'nowrite' ) ) );
			exit;
		}

		$requested = isset( $_POST['gdc_backup_path'] ) ? sanitize_text_field( wp_unslash( $_POST['gdc_backup_path'] ) ) : '';
		$target    = '' !== $requested ? realpath( $requested ) : false;
		$match     = '';

		if ( false !== $target ) {
			foreach ( self::get_backups( $config_path ) as $backup ) {
				$backup_path = realpath( $backup['path'] );

				if ( false !== $backup_path && $backup_path === $target ) {
					$match = $backup['path'];
					break;
				}
			}
		}

		if ( '' === $match ) {
			wp_safe_redirect( GDC_UI::module_url( 'wpcfg', array( 'gdc_cfg_error' => 'restore' ) ) );
			exit;
		}

		if ( self::restore_backup( $config_path, $match ) ) {
			wp_safe_redirect( GDC_UI::module_url( 'wpcfg', array( 'gdc_cfg_restored' => '1' ) ) );
			exit;
		}

		wp_safe_redirect( GDC_UI::module_url( 'wpcfg', array( 'gdc_cfg_error' => 'restore' ) ) );
		exit;
	}

	/**
	 * Renders the one-click form that enables WP_DEBUG and WP_DEBUG_LOG.
	 *
	 * Shared by the dependency notice, the first-run setup card and the
	 * dashboard widget.
	 *
	 * @param string $return_tab Tab to return to after the write.
	 * @param string $label      Optional button label; auto-detected when empty.
	 */
	public static function render_quick_enable_form( string $return_tab = 'wpcfg', string $label = '' ): void {
		$wp_debug = self::is_wp_debug_on();

		if ( '' === $label ) {
			$label = $wp_debug
				? __( 'Enable WP_DEBUG_LOG', 'globus-debug-control' )
				: __( 'Enable WP_DEBUG + WP_DEBUG_LOG', 'globus-debug-control' );
		}
		?>
		<form method="post" class="gdc-quick-debug-form">
			<?php wp_nonce_field( self::QUICK_NONCE ); ?>
			<input type="hidden" name="gdc_quick_debug" value="1">
			<input type="hidden" name="gdc_return_tab" value="<?php echo esc_attr( $return_tab ); ?>">
			<button type="submit" class="gdc-btn gdc-btn--pri gdc-btn--sm">
				<?php echo GDC_UI::icon( 'bolt', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
				<?php echo esc_html( $label ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * Renders a warning plus a one-click fix when debug constants are missing.
	 *
	 * Safe to call outside the settings <form>: the action is its own form.
	 *
	 * @param string $return_tab Tab to return to after the action.
	 */
	public static function render_dependency_notice( string $return_tab = 'wpcfg' ): void {
		$wp_debug     = self::is_wp_debug_on();
		$wp_debug_log = self::is_wp_debug_log_on();

		if ( $wp_debug && $wp_debug_log ) {
			return;
		}

		$config_path = self::find_wp_config();
		$writable    = ! empty( $config_path ) && wp_is_writable( $config_path );
		$wpcfg_url   = GDC_UI::module_url( 'wpcfg' );
		$variant     = $wp_debug ? 'info' : 'warning';
		?>
		<div class="gdc-alert gdc-alert--<?php echo esc_attr( $variant ); ?> gdc-alert--split gdc-debug-dependency">
			<div class="gdc-alert-body">
				<p>
					<strong>
						<?php
						if ( ! $wp_debug ) {
							esc_html_e( 'WP_DEBUG is off.', 'globus-debug-control' );
						} else {
							esc_html_e( 'WP_DEBUG_LOG is off.', 'globus-debug-control' );
						}
						?>
					</strong>
					<?php
					if ( ! $wp_debug ) {
						esc_html_e( 'PHP does not report debug errors, so error filtering and test errors have no effect until WP_DEBUG is enabled.', 'globus-debug-control' );
					} else {
						esc_html_e( 'WordPress does not write debug.log on its own. The plugin can still log to the path configured below.', 'globus-debug-control' );
					}
					?>
				</p>
				<p class="gdc-fs-2xs gdc-alert-note">
					<?php
					if ( $writable ) {
						esc_html_e( 'Writes to wp-config.php after creating a backup. WP_DEBUG_DISPLAY is switched off when debug mode is enabled for the first time.', 'globus-debug-control' );
					} else {
						esc_html_e( 'wp-config.php is not writable, so the constants must be enabled manually.', 'globus-debug-control' );
					}
					?>
				</p>
			</div>

			<div class="gdc-alert-actions">
				<?php if ( $writable ) : ?>
					<?php self::render_quick_enable_form( $return_tab ); ?>
				<?php else : ?>
					<a href="<?php echo esc_url( $wpcfg_url ); ?>" class="gdc-btn gdc-btn--surface gdc-btn--sm">
						<?php echo GDC_UI::icon( 'debug', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<?php esc_html_e( 'Open WP_DEBUG settings', 'globus-debug-control' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Renders the WP-Config Debug settings panel.
	 */
	public static function render(): void {
		$config_path = self::find_wp_config();
		$writable    = ! empty( $config_path ) && wp_is_writable( $config_path );
		$constants   = ! empty( $config_path ) ? self::read_constants( $config_path ) : array();
		$backups     = ! empty( $config_path ) ? self::get_backups( $config_path ) : array();

		if ( ! self::is_wp_debug_on() || ! self::is_wp_debug_log_on() ) {
			echo '<div class="gdc-dependency gdc-mb-3h">';
			self::render_dependency_notice( 'wpcfg' );
			echo '</div>';
		}
		?>
		<?php if ( empty( $config_path ) ) : ?>
			<div class="gdc-alert gdc-alert--warning gdc-mb-3h">
				<?php esc_html_e( 'wp-config.php not found. The constants cannot be read or changed.', 'globus-debug-control' ); ?>
			</div>
		<?php elseif ( ! $writable ) : ?>
			<div class="gdc-alert gdc-alert--warning gdc-mb-3h">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: file path */
						__( '%s is not writable. Changes cannot be saved until the file permissions are fixed.', 'globus-debug-control' ),
						'<code>' . esc_html( $config_path ) . '</code>'
					),
					array( 'code' => array() )
				);
				?>
			</div>
		<?php endif; ?>

		<div class="gdc-card gdc-mb-3h">
			<div class="gdc-card-pad gdc-row gdc-row--between gdc-g-3 gdc-row--wrap">
				<div class="gdc-fill">
					<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'wp-config.php constants', 'globus-debug-control' ); ?></h2>
					<?php if ( ! empty( $config_path ) ) : ?>
						<div class="gdc-fs-2xs gdc-dim gdc-mono gdc-mt-1"><?php echo esc_html( $config_path ); ?></div>
					<?php endif; ?>
				</div>
				<?php echo GDC_UI::chip( $writable ? __( 'Writable', 'globus-debug-control' ) : __( 'Read-only', 'globus-debug-control' ), $writable ? 'green' : 'amber' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
			</div>

			<form method="post">
				<?php wp_nonce_field( self::NONCE_ACTION ); ?>
				<input type="hidden" name="gdc_wpcfg_save" value="1">

				<div class="gdc-divider"></div>

				<div class="gdc-col gdc-card-pad-x">
					<?php
					foreach ( $constants as $name => $info ) :
						$raw           = (string) ( $info['raw'] ?? '' );
						$is_string_log = ( 'WP_DEBUG_LOG' === $name && '' !== $raw && ( "'" === $raw[0] || '"' === $raw[0] ) );
						$is_true       = ! empty( $info['defined'] ) && ( ! empty( $info['value'] ) || $is_string_log );
						?>
						<div class="gdc-togglerow">
							<div class="gdc-togglerow-main">
								<div class="gdc-togglerow-label"><code><?php echo esc_html( (string) $name ); ?></code></div>
								<div class="gdc-togglerow-desc">
									<?php if ( empty( $info['defined'] ) ) : ?>
										<?php esc_html_e( 'Not defined yet. It will be added on save.', 'globus-debug-control' ); ?>
									<?php else : ?>
										<?php esc_html_e( 'Currently', 'globus-debug-control' ); ?>
										<strong class="<?php echo $is_true ? 'gdc-tx-green' : 'gdc-dim'; ?>"><?php echo $is_true ? esc_html__( 'ON', 'globus-debug-control' ) : esc_html__( 'OFF', 'globus-debug-control' ); ?></strong>
										<code><?php echo esc_html( $raw ); ?></code>
									<?php endif; ?>
								</div>

								<?php if ( '' !== (string) ( $info['hint'] ?? '' ) ) : ?>
									<div class="gdc-fs-2xs gdc-dim gdc-mt-1"><?php echo esc_html( (string) $info['hint'] ); ?></div>
								<?php endif; ?>

								<?php if ( 'WP_DEBUG_LOG' === $name && $writable ) : ?>
									<label class="gdc-field gdc-mt-2h" for="gdc-wpcfg-log-path">
										<?php echo GDC_UI::field_label( __( 'Custom log file path', 'globus-debug-control' ), __( 'Relative to wp-content or an absolute path. Leave empty to write to the default debug.log.', 'globus-debug-control' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
										<input
											type="text"
											id="gdc-wpcfg-log-path"
											class="gdc-input gdc-input--mono"
											name="gdc_wpcfg[WP_DEBUG_LOG_value]"
											value="<?php echo esc_attr( $is_string_log ? (string) ( $info['value'] ?? '' ) : '' ); ?>"
											placeholder="<?php esc_attr_e( 'e.g. custom/debug.log - leave empty for true', 'globus-debug-control' ); ?>"
										/>
									</label>
								<?php endif; ?>
							</div>

							<?php echo GDC_UI::switch_control( 'gdc_wpcfg[' . $name . ']', $is_true, 'gdc-wpcfg-' . strtolower( (string) $name ), '', ! $writable, (string) $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
						</div>
					<?php endforeach; ?>
				</div>

				<?php if ( $writable ) : ?>
					<div class="gdc-divider"></div>
					<div class="gdc-card-pad gdc-row gdc-row--between gdc-g-3 gdc-row--wrap">
						<span class="gdc-dim gdc-fs-xs"><?php esc_html_e( 'A timestamped backup is created before every write.', 'globus-debug-control' ); ?></span>
						<button type="submit" class="gdc-btn gdc-btn--pri">
							<?php echo GDC_UI::icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							<?php esc_html_e( 'Save to wp-config.php', 'globus-debug-control' ); ?>
						</button>
					</div>
				<?php endif; ?>
			</form>
		</div>

		<div class="gdc-card gdc-mb-3h" id="gdc-wpconfig-backups">
			<div class="gdc-card-pad gdc-row gdc-row--between gdc-g-3 gdc-row--wrap">
				<div class="gdc-fill">
					<h2 class="gdc-section-title gdc-card-title"><?php esc_html_e( 'wp-config.php backups', 'globus-debug-control' ); ?></h2>
					<div class="gdc-fs-2xs gdc-dim gdc-mt-1"><?php esc_html_e( 'A copy is created before every write. Restoring replaces the current wp-config.php and keeps the other backups.', 'globus-debug-control' ); ?></div>
				</div>
				<?php echo GDC_UI::chip( sprintf( '%d', count( $backups ) ), 'blue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
			</div>

			<div class="gdc-divider gdc-mb-0"></div>

			<?php if ( empty( $backups ) ) : ?>
				<div class="gdc-card-pad">
					<?php echo GDC_UI::empty_state( __( 'No wp-config.php backups yet.', 'globus-debug-control' ), 'doc' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
				</div>
			<?php else : ?>
				<div class="gdc-col">
					<?php foreach ( $backups as $backup ) : ?>
						<div class="gdc-togglerow">
							<div class="gdc-togglerow-main">
								<div class="gdc-togglerow-label gdc-mono gdc-fs-2xs"><?php echo esc_html( $backup['name'] ); ?></div>
								<div class="gdc-togglerow-desc">
									<?php echo esc_html( gmdate( 'Y-m-d H:i:s', (int) $backup['time'] ) ); ?>
									<span class="gdc-dim">· <?php echo esc_html( size_format( (int) $backup['size'] ) ); ?></span>
								</div>
							</div>

							<form method="post" class="gdc-inline">
								<?php wp_nonce_field( self::RESTORE_NONCE ); ?>
								<input type="hidden" name="gdc_restore_backup" value="1">
								<input type="hidden" name="gdc_backup_path" value="<?php echo esc_attr( $backup['path'] ); ?>">
								<button type="submit" class="gdc-btn gdc-btn--surface gdc-btn--sm" <?php disabled( ! $writable ); ?> data-gdc-confirm="<?php esc_attr_e( 'Restore this backup? The current wp-config.php will be overwritten.', 'globus-debug-control' ); ?>">
									<?php echo GDC_UI::icon( 'refresh', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
									<?php esc_html_e( 'Restore', 'globus-debug-control' ); ?>
								</button>
							</form>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="gdc-grid gdc-grid--2">
			<div class="gdc-card gdc-card-pad">
				<h2 class="gdc-section-title gdc-card-title gdc-mb-3"><?php esc_html_e( 'How writes work', 'globus-debug-control' ); ?></h2>
				<div class="gdc-col gdc-g-2 gdc-fs-sm">
					<div class="gdc-row gdc-g-2 gdc-row--top">
						<?php echo GDC_UI::icon( 'shieldCheck', 'gdc-ico--sm gdc-tx-green' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<span><?php esc_html_e( 'A backup copy named wp-config.php.gdc-backup-YYYYmmdd-HHMMSS-uuuuuu is written to wp-content/gdc-backups (protected by .htaccess). The five newest copies are kept.', 'globus-debug-control' ); ?></span>
					</div>
					<div class="gdc-row gdc-g-2 gdc-row--top">
						<?php echo GDC_UI::icon( 'eye', 'gdc-ico--sm gdc-tx-blue' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<span><?php esc_html_e( 'Commented-out defines are never touched. Only the first active define is updated.', 'globus-debug-control' ); ?></span>
					</div>
					<div class="gdc-row gdc-g-2 gdc-row--top">
						<?php echo GDC_UI::icon( 'x', 'gdc-ico--sm gdc-tx-amber' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<span><?php esc_html_e( 'Turning a constant off writes false. The define stays in wp-config.php; nothing is deleted.', 'globus-debug-control' ); ?></span>
					</div>
					<div class="gdc-row gdc-g-2 gdc-row--top">
						<?php echo GDC_UI::icon( 'lock', 'gdc-ico--sm gdc-tx2' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<span><?php esc_html_e( 'Missing constants are inserted before the "stop editing" marker.', 'globus-debug-control' ); ?></span>
					</div>
				</div>
			</div>

			<div class="gdc-card gdc-card-pad">
				<h2 class="gdc-section-title gdc-card-title gdc-mb-3"><?php esc_html_e( 'Related screens', 'globus-debug-control' ); ?></h2>
				<div class="gdc-col gdc-g-1">
					<a class="gdc-link gdc-fs-sm" href="<?php echo esc_url( GDC_UI::module_url( 'log' ) ); ?>"><?php echo GDC_UI::icon( 'code', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?> <?php esc_html_e( 'Error log', 'globus-debug-control' ); ?></a>
					<a class="gdc-link gdc-fs-sm" href="<?php echo esc_url( GDC_UI::module_url( 'constants' ) ); ?>"><?php echo GDC_UI::icon( 'list', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?> <?php esc_html_e( 'All constants', 'globus-debug-control' ); ?></a>
					<a class="gdc-link gdc-fs-sm" href="<?php echo esc_url( GDC_UI::module_url( 'settings' ) ); ?>"><?php echo GDC_UI::icon( 'gear', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?> <?php esc_html_e( 'Plugin settings', 'globus-debug-control' ); ?></a>
				</div>
				<div class="gdc-divider gdc-mt-3 gdc-fs-xs gdc-dim">
					<?php esc_html_e( 'Runtime values are read from the constants above, not from the plugin options.', 'globus-debug-control' ); ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Returns the current value of WP_DEBUG as read from wp-config.php.
	 *
	 * @return bool|null True/false for the defined value, null if constant is absent.
	 */
	public static function get_wp_debug_status(): ?bool {
		$config_path = self::find_wp_config();

		if ( empty( $config_path ) ) {
			return null;
		}

		$constants = self::read_constants( $config_path );

		if ( empty( $constants['WP_DEBUG']['defined'] ) ) {
			return null;
		}

		return (bool) $constants['WP_DEBUG']['value'];
	}
}


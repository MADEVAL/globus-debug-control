<?php
/**
 * GLOBUS Debug Control - Constants Viewer
 *
 * Displays all WordPress-related PHP constants defined at runtime, grouped by
 * category. Sensitive values (auth keys, salts, DB password, DB host) are masked.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only view of WP-related runtime PHP constants.
 *
 * @package GlobusDebugControl
 */
final class GDC_Constants_Viewer {

	/**
	 * Returns the list of constant names whose values must be masked.
	 *
	 * @return string[]
	 */
	public static function sensitive_keys(): array {
		return array(
			'DB_PASSWORD',
			'DB_HOST',
			'AUTH_KEY',
			'SECURE_AUTH_KEY',
			'LOGGED_IN_KEY',
			'NONCE_KEY',
			'AUTH_SALT',
			'SECURE_AUTH_SALT',
			'LOGGED_IN_SALT',
			'NONCE_SALT',
		);
	}

	/**
	 * Returns true when a constant name looks like it holds a secret.
	 *
	 * Exact names from sensitive_keys() are always masked. Additional
	 * heuristics catch credentials defined by plugins and custom code.
	 *
	 * @param string   $name      Constant name.
	 * @param string[] $sensitive Exact names to mask.
	 * @return bool
	 */
	public static function is_sensitive_name( string $name, array $sensitive ): bool {
		if ( in_array( $name, $sensitive, true ) ) {
			return true;
		}

		$upper    = strtoupper( $name );
		$patterns = array( 'PASSWORD', 'SECRET', 'PRIVATE_KEY', 'ACCESS_KEY', 'API_KEY', 'AUTH_KEY', 'SALT', 'TOKEN' );

		foreach ( $patterns as $pattern ) {
			if ( false !== strpos( $upper, $pattern ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Formats a single constant value for display, masking sensitive ones.
	 *
	 * @param string   $name      Constant name.
	 * @param mixed    $value     Raw value.
	 * @param string[] $sensitive Names to mask.
	 * @return string
	 */
	public static function format_value( string $name, $value, array $sensitive ): string {
		if ( self::is_sensitive_name( $name, $sensitive ) ) {
			return '*** (masked)';
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		if ( null === $value ) {
			return 'null';
		}
		if ( is_array( $value ) ) {
			return 'array(' . count( $value ) . ')';
		}
		if ( is_object( $value ) ) {
			return 'object(' . get_class( $value ) . ')';
		}
		return (string) $value;
	}

	/**
	 * Returns the constant group definitions.
	 *
	 * Slugs are the stable keys used by the UI and the abilities API; labels
	 * are translated for display only.
	 *
	 * @return array<string, array{label: string, names: string[]}>
	 */
	public static function group_definitions(): array {
		return array(
			'debug'        => array(
				'label' => __( 'Debug', 'globus-debug-control' ),
				'names' => array(
					'WP_DEBUG',
					'WP_DEBUG_LOG',
					'WP_DEBUG_DISPLAY',
					'SCRIPT_DEBUG',
					'SAVEQUERIES',
					'WP_DEVELOPMENT_MODE',
				),
			),
			'performance'  => array(
				'label' => __( 'Performance', 'globus-debug-control' ),
				'names' => array(
					'WP_MEMORY_LIMIT',
					'WP_MAX_MEMORY_LIMIT',
					'WP_CACHE',
					'CONCATENATE_SCRIPTS',
					'COMPRESS_SCRIPTS',
					'COMPRESS_CSS',
					'WP_HTTP_BLOCK_EXTERNAL',
					'WP_ACCESSIBLE_HOSTS',
				),
			),
			'security'     => array(
				'label' => __( 'Security', 'globus-debug-control' ),
				'names' => array(
					'FORCE_SSL_ADMIN',
					'DISALLOW_FILE_EDIT',
					'DISALLOW_FILE_MODS',
					'DISALLOW_UNFILTERED_HTML',
				),
			),
			'database'     => array(
				'label' => __( 'Database', 'globus-debug-control' ),
				'names' => array( 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST', 'DB_CHARSET', 'DB_COLLATE' ),
			),
			'auth'         => array(
				'label' => __( 'Auth & Salts', 'globus-debug-control' ),
				'names' => array(
					'AUTH_KEY',
					'SECURE_AUTH_KEY',
					'LOGGED_IN_KEY',
					'NONCE_KEY',
					'AUTH_SALT',
					'SECURE_AUTH_SALT',
					'LOGGED_IN_SALT',
					'NONCE_SALT',
				),
			),
			'paths'        => array(
				'label' => __( 'Paths', 'globus-debug-control' ),
				'names' => array(
					'ABSPATH',
					'WPINC',
					'WP_CONTENT_DIR',
					'WP_CONTENT_URL',
					'WP_PLUGIN_DIR',
					'WP_PLUGIN_URL',
					'WPMU_PLUGIN_DIR',
					'WP_LANG_DIR',
					'WP_TEMP_DIR',
					'WP_HOME',
					'WP_SITEURL',
				),
			),
			'other-wp'     => array(
				'label' => __( 'Other WP_*', 'globus-debug-control' ),
				'names' => array(),
			),
			'plugin-theme' => array(
				'label' => __( 'Plugin & Theme', 'globus-debug-control' ),
				'names' => array(),
			),
		);
	}

	/**
	 * Returns the display label for a group slug.
	 *
	 * @param string $slug Group slug.
	 * @return string
	 */
	public static function group_label( string $slug ): string {
		$definitions = self::group_definitions();

		return isset( $definitions[ $slug ] ) ? (string) $definitions[ $slug ]['label'] : $slug;
	}

	/**
	 * Returns all user-defined constants grouped by category.
	 *
	 * WordPress core constants get dedicated groups; constants defined by
	 * plugins, themes, and custom code land in "Plugin & Theme".
	 *
	 * @return array<string, array<string, string>> Group slug => [constant_name => display_value]
	 */
	public static function get_wp_constants(): array {
		$all_constants = get_defined_constants( true );
		$user          = isset( $all_constants['user'] ) ? $all_constants['user'] : array();
		$sensitive     = self::sensitive_keys();
		$definitions   = self::group_definitions();
		$groups        = array();

		foreach ( array_keys( $definitions ) as $slug ) {
			$groups[ $slug ] = array();
		}

		$name_to_group = array();

		foreach ( $definitions as $slug => $definition ) {
			foreach ( $definition['names'] as $constant_name ) {
				$name_to_group[ $constant_name ] = $slug;
			}
		}

		foreach ( $user as $name => $value ) {
			$display = self::format_value( $name, $value, $sensitive );

			if ( isset( $name_to_group[ $name ] ) ) {
				$groups[ $name_to_group[ $name ] ][ $name ] = $display;
			} elseif ( 0 === strpos( $name, 'WP_' ) ) {
				$groups['other-wp'][ $name ] = $display;
			} else {
				$groups['plugin-theme'][ $name ] = $display;
			}
		}

		foreach ( $groups as &$constants ) {
			ksort( $constants, SORT_NATURAL | SORT_FLAG_CASE );
		}
		unset( $constants );

		return array_filter( $groups );
	}

	/**
	 * Renders the constants viewer UI.
	 */
	public static function render(): void {
		$groups    = self::get_wp_constants();
		$wpcfg_url = GDC_UI::module_url( 'wpcfg' );
		?>
		<div class="gdc-constants-viewer">

			<?php if ( empty( $groups ) ) : ?>
				<div class="gdc-empty-state">
					<?php echo GDC_UI::empty_state( __( 'No constants found.', 'globus-debug-control' ), 'code' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output. ?>
				</div>
			<?php else : ?>
				<?php $total_constants = array_sum( array_map( 'count', $groups ) ); ?>

				<div class="gdc-toolbar gdc-constants-toolbar">
					<div class="gdc-toolbar-group">
						<label class="screen-reader-text" for="gdc-constants-filter"><?php esc_html_e( 'Filter constants', 'globus-debug-control' ); ?></label>
						<input type="search" id="gdc-constants-filter" class="gdc-input" placeholder="<?php esc_attr_e( 'Filter by constant name...', 'globus-debug-control' ); ?>">
						<span class="gdc-chip">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: number of constants */
									_n( '%s constant', '%s constants', $total_constants, 'globus-debug-control' ),
									number_format_i18n( $total_constants )
								)
							);
							?>
						</span>
					</div>
					<div class="gdc-constants-actions">
						<button type="button" class="gdc-btn gdc-btn--sm gdc-btn--surface" data-gdc-constants-expand>
							<?php esc_html_e( 'Expand all', 'globus-debug-control' ); ?>
						</button>
						<button type="button" class="gdc-btn gdc-btn--sm gdc-btn--surface" data-gdc-constants-collapse>
							<?php esc_html_e( 'Collapse all', 'globus-debug-control' ); ?>
						</button>
						<button type="button" class="gdc-btn gdc-btn--sm" data-gdc-constants-copy>
							<?php echo GDC_UI::icon( 'copy', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							<?php esc_html_e( 'Copy all', 'globus-debug-control' ); ?>
						</button>
						<a href="<?php echo esc_url( $wpcfg_url ); ?>" class="gdc-btn gdc-btn--surface">
							<?php echo GDC_UI::icon( 'arrowL', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
							<?php esc_html_e( 'WP_DEBUG settings', 'globus-debug-control' ); ?>
						</a>
					</div>
				</div>

				<div class="gdc-constants-groups">
					<?php foreach ( $groups as $group_slug => $constants ) : ?>
						<?php $is_open = 'plugin-theme' !== $group_slug; ?>
						<details class="gdc-accordion gdc-constants-group" data-default-open="<?php echo $is_open ? '1' : '0'; ?>" <?php echo $is_open ? 'open' : ''; ?>>
							<summary>
								<span class="gdc-constant-group-heading"><?php echo esc_html( self::group_label( (string) $group_slug ) ); ?></span>
								<span class="gdc-accordion-count"><?php echo esc_html( number_format_i18n( count( $constants ) ) ); ?></span>
							</summary>
							<div class="gdc-accordion-body">
								<table class="gdc-table gdc-constants-table">
									<tbody>
										<?php foreach ( $constants as $const_name => $const_value ) : ?>
											<tr class="gdc-constant-row" data-name="<?php echo esc_attr( strtolower( $const_name ) ); ?>">
												<td class="gdc-constant-name"><code><?php echo esc_html( $const_name ); ?></code></td>
												<td>
													<?php if ( '*** (masked)' === $const_value ) : ?>
														<span class="gdc-chip gdc-constant-masked"><?php esc_html_e( '*** (masked)', 'globus-debug-control' ); ?></span>
													<?php else : ?>
														<code><?php echo esc_html( $const_value ); ?></code>
													<?php endif; ?>
												</td>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						</details>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}

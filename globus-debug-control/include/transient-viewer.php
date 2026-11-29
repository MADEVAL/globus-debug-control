<?php
/**
 * GLOBUS Debug Control - Transient Viewer
 *
 * Lists all WordPress transients with key, size, expiry, and per-row delete.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Displays and manages WordPress transients stored in wp_options.
 *
 * @package GlobusDebugControl
 */
final class GDC_Transient_Viewer {

	private const NONCE_DELETE = 'gdc_transient_delete';
	private const NONCE_PURGE  = 'gdc_transient_purge';

	/**
	 * Registers AJAX action hooks.
	 */
	public static function register_ajax_hooks(): void {
		add_action( 'wp_ajax_gdc_transient_delete', array( self::class, 'ajax_delete' ) );
		add_action( 'wp_ajax_gdc_transient_purge', array( self::class, 'ajax_purge_expired' ) );
	}

	/**
	 * Returns all transients from the options table with expiry and size info.
	 *
	 * Uses a LEFT JOIN to retrieve timeout in a single query.
	 *
	 * @return array<int, array{key: string, value_size: int, expires_in: int|null, is_expired: bool}>
	 */
	public static function get_transients(): array {
		global $wpdb;

		$like_key     = $wpdb->esc_like( '_transient_' ) . '%';
		$like_timeout = $wpdb->esc_like( '_transient_timeout_' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin diagnostic query.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.option_name,
				        LENGTH(t.option_value) AS value_size,
				        CAST(x.option_value AS UNSIGNED) AS timeout
				 FROM {$wpdb->options} t
				 LEFT JOIN {$wpdb->options} x
				        ON x.option_name = CONCAT('_transient_timeout_', SUBSTRING(t.option_name, 12))
				 WHERE t.option_name LIKE %s
				   AND t.option_name NOT LIKE %s
				 ORDER BY t.option_name",
				$like_key,
				$like_timeout
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$now    = time();
		$result = array();

		foreach ( $rows as $row ) {
			$key      = substr( (string) $row['option_name'], strlen( '_transient_' ) );
			$timeout  = (int) $row['timeout'];
			$result[] = array(
				'key'        => $key,
				'value_size' => (int) $row['value_size'],
				'expires_in' => $timeout > 0 ? $timeout - $now : null,
				'is_expired' => $timeout > 0 && $timeout < $now,
				'site'       => false,
			);
		}

		// On multisite, network transients live in the sitemeta table.
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			$result = array_merge( $result, self::get_site_transients() );
		}

		return $result;
	}

	/**
	 * Returns site transients (_site_transient_*) from the sitemeta table.
	 *
	 * Keys are returned with the full _site_transient_ prefix so the delete
	 * route can dispatch them to delete_site_transient().
	 *
	 * @return array<int, array{key: string, value_size: int, expires_in: int|null, is_expired: bool, site: bool}>
	 */
	private static function get_site_transients(): array {
		global $wpdb;

		if ( empty( $wpdb->sitemeta ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin diagnostic query.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.meta_key AS option_name,
				        LENGTH(t.meta_value) AS value_size,
				        CAST(x.meta_value AS UNSIGNED) AS timeout
				 FROM {$wpdb->sitemeta} t
				 LEFT JOIN {$wpdb->sitemeta} x
				        ON x.meta_key = CONCAT('_site_transient_timeout_', SUBSTRING(t.meta_key, 17))
				 WHERE t.meta_key LIKE %s
				   AND t.meta_key NOT LIKE %s
				 ORDER BY t.meta_key",
				$wpdb->esc_like( '_site_transient_' ) . '%',
				$wpdb->esc_like( '_site_transient_timeout_' ) . '%'
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$now    = time();
		$result = array();

		foreach ( $rows as $row ) {
			$timeout  = (int) $row['timeout'];
			$result[] = array(
				'key'        => (string) $row['option_name'],
				'value_size' => (int) $row['value_size'],
				'expires_in' => $timeout > 0 ? $timeout - $now : null,
				'is_expired' => $timeout > 0 && $timeout < $now,
				'site'       => true,
			);
		}

		return $result;
	}

	/**
	 * Returns aggregate summary stats for a list of transients.
	 *
	 * @param array $transients Output of get_transients().
	 * @return array{total: int, expired: int, total_size: int}
	 */
	public static function get_summary( array $transients ): array {
		$total      = count( $transients );
		$expired    = 0;
		$total_size = 0;
		foreach ( $transients as $t ) {
			$total_size += (int) $t['value_size'];
			if ( $t['is_expired'] ) {
				++$expired;
			}
		}
		return compact( 'total', 'expired', 'total_size' );
	}

	/**
	 * AJAX handler: deletes a single transient by key.
	 */
	public static function ajax_delete(): void {
		check_ajax_referer( self::NONCE_DELETE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}

		$key = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';

		if ( '' === $key ) {
			wp_send_json_error( 'Invalid key.' );
		}

		if ( function_exists( 'delete_site_transient' ) && 0 === strpos( $key, '_site_transient_' ) ) {
			delete_site_transient( substr( $key, strlen( '_site_transient_' ) ) );
			wp_send_json_success( array( 'key' => $key ) );
		}

		delete_transient( $key );
		wp_send_json_success( array( 'key' => $key ) );
	}

	/**
	 * Deletes all expired transients.
	 *
	 * Goes through delete_transient()/delete_site_transient() so object-cache
	 * copies are invalidated as well, and always deletes the matching timeout
	 * row even when the value row is already gone.
	 *
	 * @return int Number of deleted transients, or -1 when the query failed.
	 */
	public static function purge_expired(): int {
		global $wpdb;

		$deleted = self::purge_expired_from_table( false );

		if ( $deleted < 0 ) {
			return -1;
		}

		if ( function_exists( 'is_multisite' ) && is_multisite() && ! empty( $wpdb->sitemeta ) ) {
			$site_deleted = self::purge_expired_from_table( true );

			if ( $site_deleted < 0 ) {
				return -1;
			}

			$deleted += $site_deleted;
		}

		return $deleted;
	}

	/**
	 * Purges expired transients one row at a time.
	 *
	 * Each entry goes through delete_transient()/delete_site_transient() so
	 * object-cache copies are invalidated too. A leftover timeout row without a
	 * value row is deleted directly and still counted.
	 *
	 * @param bool $site Whether these are network (site) transients.
	 * @return int Deleted count, or -1 on failure.
	 */
	private static function purge_expired_from_table( bool $site ): int {
		global $wpdb;

		$prefix = $site ? '_site_transient_timeout_' : '_transient_timeout_';
		$like   = $wpdb->esc_like( $prefix ) . '%';

		if ( $site ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin bulk cleanup.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_key AS transient_name FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s AND CAST(meta_value AS UNSIGNED) < UNIX_TIMESTAMP()",
					$like
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin bulk cleanup.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT option_name AS transient_name FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < UNIX_TIMESTAMP()",
					$like
				),
				ARRAY_A
			);
		}

		if ( ! is_array( $rows ) ) {
			return -1;
		}

		$deleted = 0;

		foreach ( $rows as $row ) {
			$name = isset( $row['transient_name'] ) ? (string) $row['transient_name'] : '';

			if ( 0 !== strpos( $name, $prefix ) ) {
				continue;
			}

			$key = substr( $name, strlen( $prefix ) );

			if ( '' === $key ) {
				continue;
			}

			$result = $site ? delete_site_transient( $key ) : delete_transient( $key );

			if ( $result ) {
				++$deleted;
				continue;
			}

			// delete_transient() returns false when only the timeout row exists
			// (or the value row is already gone). Remove the leftover row so the
			// expired entry does not stay in the table forever.
			if ( $site ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Removing a leftover network timeout row.
				$wpdb->delete( $wpdb->sitemeta, array( 'meta_key' => $name ) );
			} else {
				delete_option( $name );
			}

			++$deleted;
		}

		return $deleted;
	}

	/**
	 * AJAX handler: purges all expired transients row by row.
	 */
	public static function ajax_purge_expired(): void {
		check_ajax_referer( self::NONCE_PURGE );

		if ( ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			wp_send_json_error( 'Forbidden', 403 );
		}

		$deleted = self::purge_expired();

		if ( $deleted < 0 ) {
			wp_send_json_error( 'The purge query failed.', 500 );
		}

		wp_send_json_success(
			array(
				'purged'       => true,
				'rows_deleted' => $deleted,
			)
		);
	}

	/**
	 * Returns storage diagnostics that explain an empty transient list.
	 *
	 * @return array{external_cache: bool, cache_class: string, db_error: string, transient_like_rows: int}
	 */
	public static function get_diagnostics(): array {
		global $wpdb;

		$external_cache = function_exists( 'wp_using_ext_object_cache' )
			? (bool) wp_using_ext_object_cache()
			: file_exists( WP_CONTENT_DIR . '/object-cache.php' );

		$cache_class = '';
		if ( isset( $GLOBALS['wp_object_cache'] ) && is_object( $GLOBALS['wp_object_cache'] ) ) {
			$cache_class = get_class( $GLOBALS['wp_object_cache'] );
		}

		$db_error = isset( $wpdb->last_error ) ? (string) $wpdb->last_error : '';

		$transient_like_rows = 0;
		if ( ! empty( $wpdb->options ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin diagnostic count.
			$count               = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s",
					$wpdb->esc_like( '_transient' ) . '%',
					$wpdb->esc_like( '_transient_timeout_' ) . '%'
				)
			);
			$transient_like_rows = null === $count ? 0 : (int) $count;
		}

		return compact( 'external_cache', 'cache_class', 'db_error', 'transient_like_rows' );
	}

	/**
	 * Renders the transient viewer UI.
	 */
	public static function render(): void {
		$transients  = self::get_transients();
		$summary     = self::get_summary( $transients );
		$diagnostics = self::get_diagnostics();
		$per_page    = 200;
		$page        = max( 1, isset( $_GET['tpage'] ) ? (int) $_GET['tpage'] : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$total_pages = max( 1, (int) ceil( $summary['total'] / $per_page ) );
		$page        = min( $page, $total_pages );
		$page_rows   = array_slice( $transients, ( $page - 1 ) * $per_page, $per_page );
		?>
		<script>var gdcTransient=
		<?php
		echo wp_json_encode(
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonceDelete' => wp_create_nonce( self::NONCE_DELETE ),
				'noncePurge'  => wp_create_nonce( self::NONCE_PURGE ),
			)
		);
		?>
								;</script>

		<div class="gdc-transient-viewer">

			<?php if ( $diagnostics['db_error'] ) : ?>
				<div class="gdc-alert gdc-alert--danger gdc-mb-3h">
					<p><strong><?php esc_html_e( 'Transient query failed:', 'globus-debug-control' ); ?></strong> <code><?php echo esc_html( $diagnostics['db_error'] ); ?></code></p>
				</div>
			<?php endif; ?>

			<?php if ( $diagnostics['external_cache'] ) : ?>
				<div class="gdc-alert gdc-alert--info gdc-mb-3h gdc-transient-cache-notice">
					<p>
						<strong><?php esc_html_e( 'A persistent object cache is active.', 'globus-debug-control' ); ?></strong>
						<?php esc_html_e( 'Transients are stored in the object cache (for example Redis or Memcached), not in the wp_options table. This viewer lists database rows only, so an empty table is expected and is not an error.', 'globus-debug-control' ); ?>
						<?php if ( '' !== $diagnostics['cache_class'] ) : ?>
							<code><?php echo esc_html( $diagnostics['cache_class'] ); ?></code>
						<?php endif; ?>
					</p>
				</div>
			<?php endif; ?>

			<div class="gdc-cron-summary gdc-grid gdc-grid--auto gdc-mb-3h">
				<div class="gdc-card gdc-kpi">
					<div class="gdc-row gdc-row--between">
						<span class="gdc-kpi-label"><?php esc_html_e( 'Total', 'globus-debug-control' ); ?></span>
						<span class="gdc-tx-blue"><?php echo GDC_UI::icon( 'database', 'gdc-ico--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?></span>
					</div>
					<div class="gdc-kpi-n"><span class="gdc-stat gdc-stat--sm"><?php echo esc_html( number_format_i18n( (int) $summary['total'] ) ); ?></span></div>
					<div class="gdc-kpi-sub"><?php esc_html_e( 'Stored transients', 'globus-debug-control' ); ?></div>
				</div>

				<div class="gdc-card gdc-kpi <?php echo $summary['expired'] > 0 ? 'gdc-card-warning' : 'gdc-card-ok'; ?>">
					<div class="gdc-row gdc-row--between">
						<span class="gdc-kpi-label"><?php esc_html_e( 'Expired', 'globus-debug-control' ); ?></span>
						<span class="<?php echo $summary['expired'] > 0 ? 'gdc-tx-amber' : 'gdc-tx-green'; ?>"><?php echo GDC_UI::icon( 'clock', 'gdc-ico--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?></span>
					</div>
					<div class="gdc-kpi-n"><span class="gdc-stat gdc-stat--sm <?php echo $summary['expired'] > 0 ? 'gdc-tx-amber' : ''; ?>"><?php echo esc_html( number_format_i18n( (int) $summary['expired'] ) ); ?></span></div>
					<div class="gdc-kpi-sub"><?php esc_html_e( 'Can be purged', 'globus-debug-control' ); ?></div>
				</div>

				<div class="gdc-card gdc-kpi">
					<div class="gdc-row gdc-row--between">
						<span class="gdc-kpi-label"><?php esc_html_e( 'Total size', 'globus-debug-control' ); ?></span>
						<span class="gdc-tx2"><?php echo GDC_UI::icon( 'chart', 'gdc-ico--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?></span>
					</div>
					<div class="gdc-kpi-n"><span class="gdc-stat gdc-stat--sm"><?php echo esc_html( size_format( (int) $summary['total_size'] ) ); ?></span></div>
					<div class="gdc-kpi-sub"><?php esc_html_e( 'Database rows', 'globus-debug-control' ); ?></div>
				</div>
			</div>

			<?php if ( $summary['expired'] > 0 ) : ?>
				<div class="gdc-bulkbar">
					<?php echo GDC_UI::icon( 'clock', 'gdc-ico--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
					<span>
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: number of expired transients */
								_n( '%s expired transient can be removed.', '%s expired transients can be removed.', (int) $summary['expired'], 'globus-debug-control' ),
								number_format_i18n( (int) $summary['expired'] )
							)
						);
						?>
					</span>
					<button type="button" id="gdc-transient-purge" class="gdc-btn gdc-btn--sm gdc-btn--danger gdc-ml-auto">
						<?php echo GDC_UI::icon( 'trash', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
						<?php esc_html_e( 'Purge expired', 'globus-debug-control' ); ?>
					</button>
				</div>
			<?php endif; ?>

			<?php if ( empty( $page_rows ) ) : ?>
				<div class="gdc-empty-state">
					<?php
					if ( $diagnostics['external_cache'] ) {
						$gdc_empty = __( 'No database-stored transients. Transients are kept in the active object cache.', 'globus-debug-control' );
					} elseif ( $diagnostics['transient_like_rows'] > 0 ) {
						$gdc_empty = sprintf(
							/* translators: %d: number of database rows */
							_n( 'Found %d transient-like option but could not list it. Check the database error above.', 'Found %d transient-like options but could not list them. Check the database error above.', $diagnostics['transient_like_rows'], 'globus-debug-control' ),
							$diagnostics['transient_like_rows']
						);
					} else {
						$gdc_empty = __( 'No transients found in the database. Expired entries may already have been removed, or the site may not use database transients.', 'globus-debug-control' );
					}

					echo GDC_UI::empty_state( $gdc_empty, 'transient' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped helper output.
					?>
					<?php if ( ! $diagnostics['external_cache'] && $diagnostics['transient_like_rows'] <= 0 ) : ?>
						<p class="gdc-dim gdc-fs-xs gdc-mt-2">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of database rows */
									_n( 'Database check: %d row with a transient prefix.', 'Database check: %d rows with a transient prefix.', $diagnostics['transient_like_rows'], 'globus-debug-control' ),
									$diagnostics['transient_like_rows']
								)
							);
							?>
						</p>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="gdc-card">
					<div class="gdc-table-wrap">
						<table class="gdc-table gdc-transient-table gdc-table--wide">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Key', 'globus-debug-control' ); ?></th>
									<th class="gdc-col-size"><?php esc_html_e( 'Size', 'globus-debug-control' ); ?></th>
									<th class="gdc-col-expires"><?php esc_html_e( 'Expires', 'globus-debug-control' ); ?></th>
									<th class="gdc-col-actions"></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $page_rows as $t ) : ?>
									<tr class="gdc-transient-row<?php echo $t['is_expired'] ? ' gdc-transient-expired' : ''; ?>" data-key="<?php echo esc_attr( $t['key'] ); ?>">
										<td><code class="gdc-transient-key" title="<?php echo esc_attr( $t['key'] ); ?>"><?php echo esc_html( $t['key'] ); ?></code></td>
										<td class="gdc-col-num"><?php echo esc_html( size_format( $t['value_size'] ) ); ?></td>
										<td>
											<?php
											if ( null === $t['expires_in'] ) {
												echo '<span class="gdc-dim gdc-fs-xs">' . esc_html__( 'No expiry', 'globus-debug-control' ) . '</span>';
											} elseif ( $t['is_expired'] ) {
												echo '<span class="gdc-chip gdc-chip--red gdc-badge-expired">' . esc_html__( 'Expired', 'globus-debug-control' ) . '</span>';
											} else {
												echo '<span class="gdc-chip">' . esc_html(
													sprintf(
														/* translators: %s: human-readable time difference */
														__( 'in %s', 'globus-debug-control' ),
														human_time_diff( time(), time() + (int) $t['expires_in'] )
													)
												) . '</span>';
											}
											?>
										</td>
										<td class="gdc-cron-actions">
											<button type="button" class="gdc-btn gdc-btn--sm gdc-btn--danger gdc-transient-delete"
												aria-label="<?php echo esc_attr( sprintf( /* translators: %s: transient key */ __( 'Delete transient: %s', 'globus-debug-control' ), $t['key'] ) ); ?>"
												title="<?php echo esc_attr( sprintf( /* translators: %s: transient key */ __( 'Delete transient: %s', 'globus-debug-control' ), $t['key'] ) ); ?>">
												<?php echo GDC_UI::icon( 'trash', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
												<?php esc_html_e( 'Delete', 'globus-debug-control' ); ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>

				<?php if ( $total_pages > 1 ) : ?>
					<div class="gdc-row gdc-row--between gdc-mt-3">
						<span class="gdc-dim gdc-fs-xs">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: current page, 2: total pages */
									__( 'Page %1$d of %2$d', 'globus-debug-control' ),
									$page,
									$total_pages
								)
							);
							?>
						</span>
						<div class="gdc-pager">
							<?php if ( $page > 1 ) : ?>
								<a class="gdc-btn gdc-btn--sm gdc-btn--icon" href="<?php echo esc_url( GDC_UI::module_url( 'transients', array( 'tpage' => $page - 1 ) ) ); ?>" aria-label="<?php esc_attr_e( 'Previous page', 'globus-debug-control' ); ?>">
									<?php echo GDC_UI::icon( 'arrowL', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
								</a>
							<?php endif; ?>
							<?php if ( $page < $total_pages ) : ?>
								<a class="gdc-btn gdc-btn--sm gdc-btn--icon" href="<?php echo esc_url( GDC_UI::module_url( 'transients', array( 'tpage' => $page + 1 ) ) ); ?>" aria-label="<?php esc_attr_e( 'Next page', 'globus-debug-control' ); ?>">
									<?php echo GDC_UI::icon( 'arrowR', 'gdc-ico--xs' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static sprite markup. ?>
								</a>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}
}

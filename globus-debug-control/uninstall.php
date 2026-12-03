<?php
/**
 * GLOBUS Debug Control - Uninstall
 *
 * Removes plugin options, transients and the mu-plugin dropin when the plugin
 * is deleted. Multisite installations are cleaned site by site.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! function_exists( 'globus_debug_control_uninstall_site' ) ) {
	/**
	 * Deletes this plugin's data for one site.
	 */
	function globus_debug_control_uninstall_site(): void {
		delete_option( 'globus_debug_control_options' );
		delete_option( 'gdc_options' ); // Legacy key - remove if present.
		delete_option( 'gdc_http_log_capturing' );
		delete_option( 'gdc_http_log_lock' );
		delete_option( 'gdc_cron_log_capturing' );
		delete_option( 'gdc_cron_log_lock' );
		delete_option( 'gdc_last_fatal' );
		delete_option( 'gdc_fatal_history' );
		delete_option( 'gdc_fatal_mail_failures' );
		delete_option( 'gdc_fatal_mail_circuit' );
		delete_option( 'gdc_mu_dropin_version' );
		delete_transient( 'gdc_http_log' );
		delete_transient( 'gdc_cron_log' );
		delete_metadata( 'user', 0, 'gdc_log_seen_size', '', true );

		global $wpdb;

		if ( ! empty( $wpdb->options ) ) {
			$like = $wpdb->esc_like( '_transient_gdc_cron_src_' ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Uninstall cleanup of cached cron lookups.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );

			$mail_like = $wpdb->esc_like( '_transient_gdc_fatal_mail_' ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Uninstall cleanup of fatal alert dedupe transients.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $mail_like ) );
		}
	}
}

globus_debug_control_uninstall_site();

if ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'get_sites' ) ) {
	$globus_debug_control_sites = get_sites( array( 'fields' => 'ids' ) );

	foreach ( $globus_debug_control_sites as $globus_debug_control_site_id ) {
		switch_to_blog( (int) $globus_debug_control_site_id );
		globus_debug_control_uninstall_site();
		restore_current_blog();
	}
}

if ( ! function_exists( 'globus_debug_control_remove_wp_config_backups' ) ) {
	/**
	 * Removes wp-config.php backups created before debug constant writes.
	 *
	 * Current versions store them in wp-content/gdc-backups; older versions
	 * left them next to wp-config.php in the web root, where they can leak
	 * database credentials. Both locations are cleaned up.
	 */
	function globus_debug_control_remove_wp_config_backups(): void {
		$config_path = defined( 'ABSPATH' )
			? rtrim( (string) ABSPATH, '/\\' ) . '/wp-config.php'
			: '';

		$legacy = '' === $config_path ? array() : glob( $config_path . '.gdc-backup-*' );

		foreach ( (array) $legacy as $legacy_backup ) {
			if ( is_file( $legacy_backup ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Uninstall cleanup of a plugin-owned backup file.
				@unlink( $legacy_backup );
			}
		}

		if ( ! defined( 'WP_CONTENT_DIR' ) || '' === (string) WP_CONTENT_DIR ) {
			return;
		}

		$backup_dir = rtrim( (string) WP_CONTENT_DIR, '/\\' ) . '/gdc-backups';

		if ( ! is_dir( $backup_dir ) ) {
			return;
		}

		$files = glob( $backup_dir . '/wp-config.php.gdc-backup-*' );

		foreach ( (array) $files as $backup ) {
			if ( is_file( $backup ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Uninstall cleanup of a plugin-owned backup file.
				@unlink( $backup );
			}
		}

		foreach ( array( '.htaccess', 'index.php', 'index.html' ) as $guard ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Uninstall cleanup of guard files.
			@unlink( $backup_dir . '/' . $guard );
		}

		$remaining = scandir( $backup_dir );

		if ( is_array( $remaining ) && 2 === count( $remaining ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove the now-empty plugin directory.
			@rmdir( $backup_dir );
		}
	}
}

globus_debug_control_remove_wp_config_backups();

// Remove mu-plugin dropin if it exists.
$globus_debug_control_mu_file = ( defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : ( WP_CONTENT_DIR . '/mu-plugins' ) ) . '/gdc-early-loader.php';
if ( file_exists( $globus_debug_control_mu_file ) ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading mu-plugin file to verify ownership before deletion.
	$globus_debug_control_content = @file_get_contents( $globus_debug_control_mu_file );
	if ( false !== $globus_debug_control_content && false !== strpos( $globus_debug_control_content, 'GLOBUS Debug Control' ) ) {
		// wp_delete_file() lives in wp-admin/includes/file.php which is NOT loaded
		// during uninstall - use a plain unlink instead.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Uninstall context, wp_delete_file() is unavailable.
		@unlink( $globus_debug_control_mu_file );
	}
}

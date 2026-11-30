<?php
/**
 * GLOBUS Debug Control - Admin bar indicator
 *
 * Shows the debug state and the number of log lines added since the log was
 * last opened, with quick links to the log screen.
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the plugin node to the WordPress admin bar.
 *
 * @package GlobusDebugControl
 */
final class GDC_Admin_Bar {

	private const NODE_ID = 'gdc-debug';

	/**
	 * Adds the root node and its children.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar instance.
	 */
	public static function add_nodes( $bar ): void {
		if ( ! is_admin() || ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			return;
		}

		$state = GDC_Log_Viewer::get_debug_state();
		$new   = GDC_Log_Viewer::get_new_error_count();

		$title  = '<span class="ab-icon dashicons dashicons-warning" aria-hidden="true"></span>';
		$title .= '<span class="gdc-ab-title">' . esc_html( $state['wp_debug'] ? __( 'Debug ON', 'globus-debug-control' ) : __( 'Debug OFF', 'globus-debug-control' ) ) . '</span>';

		if ( $new > 0 ) {
			$title .= '<span class="gdc-ab-count">' . esc_html( $new > 99 ? '99+' : number_format_i18n( $new ) ) . '</span>';
		}

		$bar->add_node(
			array(
				'id'    => self::NODE_ID,
				'title' => $title,
				'href'  => GDC_UI::module_url( 'log' ),
				'meta'  => array(
					'class' => 'gdc-ab-root ' . ( $state['wp_debug'] ? 'is-on' : 'is-off' ),
				),
			)
		);

		$status  = $state['wp_debug'] ? __( 'WP_DEBUG: ON', 'globus-debug-control' ) : __( 'WP_DEBUG: OFF', 'globus-debug-control' );
		$status .= ' · ';
		$status .= $state['logging_active'] ? __( 'Logging active', 'globus-debug-control' ) : __( 'Logging inactive', 'globus-debug-control' );

		$bar->add_node(
			array(
				'id'     => self::NODE_ID . '-status',
				'parent' => self::NODE_ID,
				'title'  => esc_html( $status ),
				'meta'   => array( 'class' => 'gdc-ab-status' ),
			)
		);

		$bar->add_node(
			array(
				'id'     => self::NODE_ID . '-open',
				'parent' => self::NODE_ID,
				'title'  => esc_html__( 'Open error log', 'globus-debug-control' ),
				'href'   => GDC_UI::module_url( 'log' ),
			)
		);

		$bar->add_node(
			array(
				'id'     => self::NODE_ID . '-download',
				'parent' => self::NODE_ID,
				'title'  => esc_html__( 'Download log', 'globus-debug-control' ),
				'href'   => wp_nonce_url(
					GDC_UI::module_url( 'log', array( 'gdc_dl' => '1' ) ),
					'gdc_log_download'
				),
			)
		);

		$bar->add_node(
			array(
				'id'     => self::NODE_ID . '-clear',
				'parent' => self::NODE_ID,
				'title'  => esc_html__( 'Clear log', 'globus-debug-control' ),
				'href'   => GDC_Log_Viewer::admin_bar_clear_url(),
			)
		);
	}

	/**
	 * Adds the admin bar badge styles.
	 */
	public static function enqueue(): void {
		if ( ! is_admin() || ! current_user_can( \Globus_Debug_Control::manage_capability() ) ) {
			return;
		}

		$css = '#wpadminbar .gdc-ab-title{display:inline-block;margin-left:4px}'
			. '#wpadminbar .gdc-ab-count{display:inline-block;min-width:18px;padding:0 5px;margin-left:6px;border-radius:9px;'
			. 'background:#d63638;color:#fff;font-size:11px;line-height:18px;text-align:center;font-weight:600}'
			. '#wpadminbar .gdc-ab-root.is-off .ab-icon:before{color:#dba617}'
			. '#wpadminbar .gdc-ab-status{color:#a7aaad;cursor:default}';

		wp_add_inline_style( 'admin-bar', $css );
	}
}

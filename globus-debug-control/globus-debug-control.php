<?php
/**
 * Plugin Name: GLOBUS Debug Control
 * Plugin URI: https://globus.studio
 * Description: Full WordPress debug mode control: error type filtering, display and logging management, php-error body class removal.
 * Version: 2.7.0
 * Author: Yevhen Leonidov
 * Author URI: https://leonidov.dev
 * Requires at least: 5.2
 * Requires PHP: 7.4
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: globus-debug-control
 * Domain Path: /languages
 *
 * @package GlobusDebugControl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'GDC_FILE', __FILE__ );
define( 'GDC_DIR', __DIR__ );
define( 'GDC_INCLUDES', __DIR__ . '/include' );
define( 'GDC_ASSETS_URL', plugin_dir_url( __FILE__ ) . 'assets/' );
define( 'GDC_PROMO_ENABLED', true );

require_once GDC_INCLUDES . '/class-gdc-options-schema.php';
require_once GDC_INCLUDES . '/trait-error-control.php';
require_once GDC_INCLUDES . '/trait-mu-dropin.php';
require_once GDC_INCLUDES . '/trait-admin-settings.php';
require_once GDC_INCLUDES . '/trait-admin-page.php';

/**
 * Lazily loads plugin classes so front-end requests only pay for what they use.
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$map = array(
			'GDC_Log_Viewer'       => 'log-viewer.php',
			'GDC_Admin_Bar'        => 'admin-bar.php',
			'GDC_Cron_Viewer'      => 'cron-viewer.php',
			'GDC_WpConfig_Debug'   => 'wp-config-debug.php',
			'GDC_Transient_Viewer' => 'transient-viewer.php',
			'GDC_Options_Viewer'   => 'options-viewer.php',
			'GDC_Overview'         => 'overview.php',
			'GDC_Http_Log'         => 'http-log.php',
			'GDC_Cron_Log'         => 'cron-log.php',
			'GDC_Constants_Viewer' => 'constants-viewer.php',
			'GDC_Abilities'        => 'abilities.php',
			'GDC_Site_Health'      => 'site-health.php',
			'GDC_Fatal_Mailer'     => 'fatal-mailer.php',
			'GDC_UI'               => 'ui/class-gdc-ui.php',
		);

		if ( isset( $map[ $class_name ] ) ) {
			require_once GDC_INCLUDES . '/' . $map[ $class_name ];
		}
	}
);

/**
 * Main plugin class.
 *
 * Bootstraps all traits, registers WordPress hooks, and manages the singleton lifecycle.
 *
 * @package GlobusDebugControl
 */
final class Globus_Debug_Control {

	use GDC_Error_Control;
	use GDC_Mu_Dropin;
	use GDC_Admin_Settings;
	use GDC_Admin_Page;

	private const OPT            = 'globus_debug_control_options';
	private const VERSION        = '2.7.0';
	private const MU_FILE        = 'gdc-early-loader.php';
	private const MU_VERSION_OPT = 'gdc_mu_dropin_version';

	/**
	 * Singleton class instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Returns the singleton instance, creating it on first call.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Prevents cloning of the singleton instance.
	 */
	private function __clone() {}
	/**
	 * Prevents unserializing of the singleton instance.
	 */
	public function __wakeup() {}

	/**
	 * Bootstraps the plugin.
	 *
	 * Runs early error-control initialisation and registers all WordPress hooks.
	 */
	private function __construct() {
		$this->early_init();

		add_action( 'plugins_loaded', array( $this, 'plugins_loaded' ), 1 );
		add_action( 'wp_loaded', array( $this, 'on_wp_loaded' ), PHP_INT_MAX );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'handle_module_actions' ) );
		add_action( 'admin_init', array( $this, 'maybe_sync_fatal_history' ), 5 );
		add_action( 'wp_abilities_api_categories_init', array( 'GDC_Abilities', 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( 'GDC_Abilities', 'register' ) );
		add_action( 'admin_init', array( $this, 'maybe_upgrade_mu_dropin' ), 1, 0 );
		add_action( 'upgrader_process_complete', array( $this, 'on_upgrader_process_complete' ), 10, 0 );
		add_action( 'activated_plugin', array( 'GDC_Cron_Viewer', 'flush_hook_source_cache' ), 10, 0 );
		add_action( 'deactivated_plugin', array( 'GDC_Cron_Viewer', 'flush_hook_source_cache' ), 10, 0 );
		add_action( 'switch_theme', array( 'GDC_Cron_Viewer', 'flush_hook_source_cache' ), 10, 0 );
		add_action( 'upgrader_process_complete', array( 'GDC_Cron_Viewer', 'flush_hook_source_cache' ), 10, 0 );
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'init', array( $this, 'maybe_redirect_legacy_url' ), 1 );
		add_action( 'wp_ajax_gdc_toggle_setting', array( $this, 'ajax_toggle_setting' ) );
		add_action( 'wp_ajax_gdc_fatal_mail_test', array( 'GDC_Fatal_Mailer', 'ajax_send_test' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'add_dashboard_widgets' ) );
		add_action( 'admin_bar_menu', array( 'GDC_Admin_Bar', 'add_nodes' ), 80 );
		add_filter( 'site_status_tests', array( 'GDC_Site_Health', 'register_tests' ) );
		add_action( 'admin_enqueue_scripts', array( 'GDC_Admin_Bar', 'enqueue' ) );
		add_action( 'after_setup_theme', array( $this, 'early_body_class_filter' ), 1 );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_php_error_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_settings_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_dashboard_assets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'frontend_enqueue_php_error_assets' ) );

		if ( get_option( 'gdc_http_log_capturing', false ) ) {
			add_action( 'http_api_debug', array( 'GDC_Http_Log', 'on_request' ), 10, 5 );
			add_filter( 'pre_http_request', array( 'GDC_Http_Log', 'record_start_time' ), 10, 3 );
		}

		if ( get_option( 'gdc_cron_log_capturing', false ) ) {
			// Runs before WP-Cron dispatches its due events, so the boundaries are in place.
			add_action( 'init', array( 'GDC_Cron_Log', 'maybe_trace' ), 1 );
		}

		add_filter( 'body_class', array( $this, 'filter_body_class' ), PHP_INT_MAX );
		add_filter( 'admin_body_class', array( $this, 'filter_admin_body_class' ), PHP_INT_MAX );
		// Note: enable_wp_debug_mode_checks is intentionally NOT registered here -
		// wp_debug_mode() runs in wp-settings.php before any plugin or mu-plugin
		// loads, so a regular-plugin registration can never take effect.
		// The early-loader mu-plugin keeps its own registration for robustness.

		register_deactivation_hook( GDC_FILE, array( $this, 'on_deactivation' ) );

		add_filter( 'plugin_action_links_' . plugin_basename( GDC_FILE ), array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Returns the plugin version.
	 *
	 * @return string
	 */
	public static function version(): string {
		return self::VERSION;
	}

	/**
	 * Returns the capability required to manage the plugin, filterable.
	 *
	 * @param string $context Optional context label for the filter.
	 * @return string
	 */
	public static function manage_capability( string $context = '' ): string {
		return (string) apply_filters( 'gdc_manage_capability', 'manage_options', $context );
	}

	/**
	 * Delegates admin action handling to submodule classes.
	 */
	public function handle_module_actions(): void {
		$this->handle_settings_export();
		$this->handle_settings_import();
		GDC_Log_Viewer::handle_clear_action();
		GDC_Log_Viewer::handle_clear_fatal_action();
		GDC_Log_Viewer::handle_admin_bar_clear_action();
		GDC_Log_Viewer::handle_download_action();
		GDC_Log_Viewer::handle_csv_action();
		GDC_Http_Log::handle_csv_action();
		GDC_Cron_Viewer::handle_csv_action();
		GDC_WpConfig_Debug::handle_action();
		GDC_WpConfig_Debug::handle_quick_enable_action();
		GDC_WpConfig_Debug::handle_restore_action();
		GDC_Overview::handle_dismiss_action();
	}

	/**
	 * Prepends a Settings link to the plugin row in the Plugins list screen.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[] Modified action links with Settings prepended.
	 */
	public function plugin_action_links( array $links ): array {
		$settings_link = '<a href="' . esc_url( GDC_UI::page_url() ) . '">' . esc_html__( 'Dashboard', 'globus-debug-control' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}
}

Globus_Debug_Control::instance();

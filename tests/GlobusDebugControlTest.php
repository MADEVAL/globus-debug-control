<?php
declare(strict_types=1);

namespace GDC\Tests;

final class GlobusDebugControlTest extends WordPressTestCase {
	protected function setUp(): void {
		parent::setUp();

		$property = new \ReflectionProperty(\Globus_Debug_Control::class, 'mu_dropin_cache');
		if (PHP_VERSION_ID < 80100) {
			$property->setAccessible(true);
		}
		$property->setValue(null, null);
	}

	public function testGetOptionsMigratesLegacyOptionsAndNormalizesValues(): void {
		$options = $this->setLegacyOnlyOptions([
			'enabled' => '1',
			'suppress_notices' => '',
			'suppress_deprecated' => '1',
			'suppress_warnings' => '1',
			'display_errors_mode' => 'broken',
			'log_path' => " logs/debug.log \n",
			'log_max_size_mb' => 999,
		]);

		$this->assertSame(1, $options['enabled']);
		$this->assertSame(0, $options['suppress_notices']);
		$this->assertSame(1, $options['suppress_warnings']);
		$this->assertSame('inherit', $options['display_errors_mode']);
		$this->assertSame('logs/debug.log', $options['log_path']);
		$this->assertSame(100, $options['log_max_size_mb']);
		$this->assertSame([
			'enabled' => '1',
			'suppress_notices' => '',
			'suppress_deprecated' => '1',
			'suppress_warnings' => '1',
			'display_errors_mode' => 'broken',
			'log_path' => " logs/debug.log \n",
			'log_max_size_mb' => 999,
		], $this->state('updated_options')['globus_debug_control_options']);
		$this->assertContains('gdc_options', $this->state('deleted_options'));
	}

	public function testBuildSuppressMaskIncludesSelectedErrorTypes(): void {
		$mask = $this->invokePrivate('build_suppress_mask', [[
			'suppress_deprecated' => 1,
			'suppress_notices' => 1,
			'suppress_warnings' => 1,
			'suppress_strict' => 1,
		]]);

		$this->assertSame(E_DEPRECATED, $mask & E_DEPRECATED);
		$this->assertSame(E_USER_DEPRECATED, $mask & E_USER_DEPRECATED);
		$this->assertSame(E_NOTICE, $mask & E_NOTICE);
		$this->assertSame(E_USER_NOTICE, $mask & E_USER_NOTICE);
		$this->assertSame(E_WARNING, $mask & E_WARNING);
		$this->assertSame(E_USER_WARNING, $mask & E_USER_WARNING);

		if (version_compare(PHP_VERSION, '8.0.0', '<') && defined('E_STRICT')) {
			$this->assertSame(E_STRICT, $mask & E_STRICT);
		}
	}

	public function testResolveLogPathConvertsRelativePathIntoWpContentPath(): void {
		$path = $this->plugin()->resolve_log_path([
			'log_path' => 'logs/debug.log',
		]);

		$this->assertSame(str_replace('\\', '/', WP_CONTENT_DIR . '/logs/debug.log'), $path);
	}

	public function testSanitizeOptionsClampsValuesAndSanitizesText(): void {
		$options = $this->plugin()->sanitize_options([
			'enabled' => '1',
			'log_enabled' => '1',
			'display_errors_mode' => 'invalid-mode',
			'log_path' => " custom/debug.log\n",
			'log_max_size_mb' => 500,
		]);

		$this->assertSame(1, $options['enabled']);
		$this->assertSame(1, $options['log_enabled']);
		$this->assertSame('inherit', $options['display_errors_mode']);
		$this->assertSame('custom/debug.log', $options['log_path']);
		$this->assertSame(100, $options['log_max_size_mb']);
		$this->assertSame(0, $options['install_mu_dropin']);
	}

	public function testSanitizeOptionsAcceptsEveryRefreshInterval(): void {
		foreach ([0, 3, 5, 10] as $interval) {
			$options = $this->plugin()->sanitize_options(['log_refresh_interval' => $interval]);

			$this->assertSame($interval, $options['log_refresh_interval']);
		}
	}

	public function testSanitizeOptionsRejectsUnknownRefreshInterval(): void {
		$options = $this->plugin()->sanitize_options(['log_refresh_interval' => 7]);

		$this->assertSame(5, $options['log_refresh_interval']);
	}

	public function testSanitizeOptionsClampsHttpLogLimit(): void {
		$this->assertSame(50, $this->plugin()->sanitize_options(['http_log_max_entries' => 10])['http_log_max_entries']);
		$this->assertSame(2000, $this->plugin()->sanitize_options(['http_log_max_entries' => 5000])['http_log_max_entries']);
		$this->assertSame(250, $this->plugin()->sanitize_options(['http_log_max_entries' => 250])['http_log_max_entries']);
	}

	public function testSanitizeOptionsClampsCronLogLimit(): void {
		$this->assertSame(50, $this->plugin()->sanitize_options(['cron_log_max_entries' => 10])['cron_log_max_entries']);
		$this->assertSame(2000, $this->plugin()->sanitize_options(['cron_log_max_entries' => 5000])['cron_log_max_entries']);
		$this->assertSame(250, $this->plugin()->sanitize_options(['cron_log_max_entries' => 250])['cron_log_max_entries']);
	}

	public function testSanitizeOptionsClampsFatalHistoryDays(): void {
		$this->assertSame(0, $this->plugin()->sanitize_options(['fatal_history_days' => -5])['fatal_history_days']);
		$this->assertSame(3650, $this->plugin()->sanitize_options(['fatal_history_days' => 5000])['fatal_history_days']);
		$this->assertSame(7, $this->plugin()->sanitize_options(['fatal_history_days' => 7])['fatal_history_days']);
	}

	public function testSanitizeOptionsValidatesFatalEmailSettings(): void {
		$this->assertSame('', $this->plugin()->sanitize_options(['fatal_email_recipient' => 'not-an-email'])['fatal_email_recipient']);
		$this->assertSame('dev@example.test', $this->plugin()->sanitize_options(['fatal_email_recipient' => 'dev@example.test'])['fatal_email_recipient']);
		$this->assertSame(1, $this->plugin()->sanitize_options(['fatal_email_max_per_hour' => 0])['fatal_email_max_per_hour']);
		$this->assertSame(50, $this->plugin()->sanitize_options(['fatal_email_max_per_hour' => 500])['fatal_email_max_per_hour']);
	}

	public function testOptionSchemaDeclaresRefreshInterval(): void {
		$definitions = \GDC_Options_Schema::definitions();

		$this->assertArrayHasKey('log_refresh_interval', $definitions);
		$this->assertSame(5, $definitions['log_refresh_interval']['default']);
		$this->assertSame([0, 3, 5, 10], $definitions['log_refresh_interval']['enum']);
	}

	public function testFilterBodyClassRemovesPhpErrorWhenFeatureEnabled(): void {
		$this->refreshOptions([
			'enabled' => 1,
			'remove_php_error_bodyclass' => 1,
		]);

		$classes = $this->plugin()->filter_body_class(['home', 'php-error', 'page']);

		$this->assertSame(['home', 'page'], $classes);
	}

	public function testFilterAdminBodyClassKeepsClassesWhenFeatureDisabled(): void {
		$this->refreshOptions([
			'enabled' => 1,
			'remove_php_error_bodyclass' => 0,
		]);

		$classes = $this->plugin()->filter_admin_body_class('wp-admin php-error branch-6-9');

		$this->assertSame('wp-admin php-error branch-6-9', $classes);
	}

	public function testPluginActionLinksPrependsSettingsLink(): void {
		$links = $this->plugin()->plugin_action_links(['Existing']);

		$this->assertStringContainsString('admin.php?page=globus-debug-control', $links[0]);
		$this->assertStringContainsString('Dashboard', $links[0]);
		$this->assertSame('Existing', $links[1]);
	}

	public function testGenerateMuContentIncludesMigrationAndVersionInfo(): void {
		$content = $this->invokePrivate('generate_mu_content');
		$version = (string) (new \ReflectionClass(\Globus_Debug_Control::class))->getReflectionConstant('VERSION')->getValue();

		$this->assertStringContainsString('Auto-generated by GLOBUS Debug Control v' . $version, $content);
		$this->assertStringContainsString("get_option( 'globus_debug_control_options'", $content);
		$this->assertStringContainsString("delete_option( 'gdc_options' )", $content);
		$this->assertStringContainsString("add_filter( 'enable_wp_debug_mode_checks', '__return_false', 1 );", $content);
	}

	public function testGenerateMuContentDisablesLoggingWhenOptionOff(): void {
		$content = $this->invokePrivate('generate_mu_content');

		$this->assertStringContainsString("empty( \$gdc_opts['log_enabled'] )", $content);
		$this->assertStringContainsString("ini_set( 'log_errors', '0' );", $content);
		$this->assertStringContainsString("ini_set( 'error_log', DIRECTORY_SEPARATOR === '\\\\' ? 'NUL' : '/dev/null' );", $content);
	}

	public function testInstallAndRemoveMuDropinManageOwnedFile(): void {
		$path = str_replace('\\', '/', WPMU_PLUGIN_DIR . '/gdc-early-loader.php');

		$this->assertTrue($this->plugin()->install_mu_dropin());
		$this->assertFileExists($path);
		$this->assertStringContainsString('GLOBUS Debug Control - Early Loader', (string) file_get_contents($path));

		$this->assertTrue($this->plugin()->remove_mu_dropin());
		$this->assertFileDoesNotExist($path);
	}

	public function testInstallMuDropinStoresVersionForAutoUpgrade(): void {
		$version = (string) (new \ReflectionClass(\Globus_Debug_Control::class))->getReflectionConstant('VERSION')->getValue();

		$this->plugin()->install_mu_dropin();

		$this->assertSame($version, $this->state('options')['gdc_mu_dropin_version']);
	}

	public function testRemoveMuDropinDeletesStoredVersion(): void {
		$this->plugin()->install_mu_dropin();
		$this->plugin()->remove_mu_dropin();

		$this->assertArrayNotHasKey('gdc_mu_dropin_version', $this->state('options'));
	}

	public function testMaybeUpgradeMuDropinRegeneratesStaleCopy(): void {
		$path    = str_replace('\\', '/', WPMU_PLUGIN_DIR . '/gdc-early-loader.php');
		$version = (string) (new \ReflectionClass(\Globus_Debug_Control::class))->getReflectionConstant('VERSION')->getValue();

		$this->refreshOptions(['enabled' => 1, 'install_mu_dropin' => 1]);
		$this->plugin()->install_mu_dropin();
		file_put_contents($path, "<?php\n// GLOBUS Debug Control stale dropin\n");
		update_option('gdc_mu_dropin_version', '0.0.1');

		$this->plugin()->maybe_upgrade_mu_dropin();

		$this->assertStringContainsString(
			'Auto-generated by GLOBUS Debug Control v' . $version,
			(string) file_get_contents($path)
		);
		$this->assertSame($version, $this->state('options')['gdc_mu_dropin_version']);
	}

	public function testMaybeUpgradeMuDropinRestoresMissingFileWhenEnabled(): void {
		$path = str_replace('\\', '/', WPMU_PLUGIN_DIR . '/gdc-early-loader.php');

		$this->refreshOptions(['enabled' => 1, 'install_mu_dropin' => 1]);
		update_option('gdc_mu_dropin_version', '0.0.1');

		$this->plugin()->maybe_upgrade_mu_dropin();

		$this->assertFileExists($path);
		$this->assertStringContainsString('GLOBUS Debug Control - Early Loader', (string) file_get_contents($path));
	}

	public function testMaybeUpgradeMuDropinSkipsWhenVersionMatches(): void {
		$path = str_replace('\\', '/', WPMU_PLUGIN_DIR . '/gdc-early-loader.php');

		$this->refreshOptions(['enabled' => 1, 'install_mu_dropin' => 1]);
		$this->plugin()->install_mu_dropin();
		$before = (string) file_get_contents($path);

		$this->plugin()->maybe_upgrade_mu_dropin();

		$this->assertSame($before, (string) file_get_contents($path));
	}

	public function testOnUpgraderProcessCompleteRegeneratesDropin(): void {
		$path    = str_replace('\\', '/', WPMU_PLUGIN_DIR . '/gdc-early-loader.php');
		$version = (string) (new \ReflectionClass(\Globus_Debug_Control::class))->getReflectionConstant('VERSION')->getValue();

		$this->refreshOptions(['enabled' => 1, 'install_mu_dropin' => 1]);
		$this->plugin()->install_mu_dropin();
		file_put_contents($path, "<?php\n// GLOBUS Debug Control old\n");
		update_option('gdc_mu_dropin_version', '0.0.1');

		$this->plugin()->on_upgrader_process_complete();

		$this->assertStringContainsString(
			'Auto-generated by GLOBUS Debug Control v' . $version,
			(string) file_get_contents($path)
		);
	}

	public function testMaybeUpgradeMuDropinLeavesMissingDropinAbsent(): void {
		$this->refreshOptions(['enabled' => 1, 'install_mu_dropin' => 0]);
		update_option('gdc_mu_dropin_version', '0.0.1');

		$this->plugin()->maybe_upgrade_mu_dropin();

		$this->assertFileDoesNotExist(WPMU_PLUGIN_DIR . '/gdc-early-loader.php');
		$this->assertArrayNotHasKey('gdc_mu_dropin_version', $this->state('options'));
	}

	public function testInstallMuDropinDoesNotOverwriteForeignFile(): void {
		$path = WPMU_PLUGIN_DIR . '/gdc-early-loader.php';
		file_put_contents($path, "<?php\n// foreign dropin\n");

		$this->assertFalse($this->plugin()->install_mu_dropin());
		$this->assertSame("<?php\n// foreign dropin\n", (string) file_get_contents($path));
	}

	public function testRemoveMuDropinDoesNotDeleteForeignFile(): void {
		$path = WPMU_PLUGIN_DIR . '/gdc-early-loader.php';
		file_put_contents($path, "<?php\n// foreign dropin\n");

		$this->assertFalse($this->plugin()->remove_mu_dropin());
		$this->assertFileExists($path);
	}

	public function testIsApiContextDetectsHeartbeatRequest(): void {
		$_POST['action'] = 'heartbeat';

		$this->assertTrue($this->invokePrivate('is_api_context'));
	}

	public function testIsApiContextReturnsFalseForNormalRequest(): void {
		$_POST = [];

		$this->assertFalse($this->invokePrivate('is_api_context'));
	}

	public function testIsApiContextDetectsAjax(): void {
		$GLOBALS['gdc_test_state']['doing_ajax'] = true;

		$this->assertTrue($this->invokePrivate('is_api_context'));
	}

	public function testFilterBodyClassDoesNotRemoveWhenPluginDisabled(): void {
		$this->refreshOptions([
			'enabled' => 0,
			'remove_php_error_bodyclass' => 1,
		]);

		$classes = $this->plugin()->filter_body_class(['home', 'php-error', 'page']);

		$this->assertContains('php-error', $classes);
	}

	public function testFilterAdminBodyClassRemovesPhpErrorWhenEnabled(): void {
		$this->refreshOptions([
			'enabled' => 1,
			'remove_php_error_bodyclass' => 1,
		]);

		$result = $this->plugin()->filter_admin_body_class('wp-admin php-error page-template');

		$this->assertStringNotContainsString('php-error', $result);
		$this->assertStringContainsString('wp-admin', $result);
	}

	public function testOnDeactivationRemovesOwnedMuDropin(): void {
		$this->plugin()->install_mu_dropin();
		$path = str_replace('\\', '/', WPMU_PLUGIN_DIR . '/gdc-early-loader.php');
		$this->assertFileExists($path);

		$this->plugin()->on_deactivation();

		$this->assertFileDoesNotExist($path);
	}

	public function testRegisterSettingsRegistersOptionOnly(): void {
		$this->plugin()->register_settings();

		$state      = $this->state();
		$registered = array_column( $state['registered_settings'], 'name' );

		$this->assertContains( 'globus_debug_control_options', $registered );
		$this->assertEmpty( $state['settings_fields'], 'The custom form does not register Settings API fields.' );
	}

	public function testRegisterSettingsDoesNotAutoloadPluginOptions(): void {
		$this->plugin()->register_settings();

		foreach ($this->state('registered_settings') as $setting) {
			if ('globus_debug_control_options' === $setting['name']) {
				$this->assertSame(false, $setting['args']['autoload']);
				return;
			}
		}

		$this->fail('Plugin option not registered');
	}

	public function testConstructorRegistersCoreHooksAndCaptureListeners(): void {
		$this->refreshOptions(['enabled' => 1]);
		$GLOBALS['gdc_test_state']['options']['gdc_http_log_capturing'] = 1;

		$class      = new \ReflectionClass(\Globus_Debug_Control::class);
		$instance   = $class->newInstanceWithoutConstructor();
		$constructor = $class->getConstructor();
		$constructor->invoke($instance);

		$actions = array_column($this->state('actions'), 'hook');
		$filters = array_column($this->state('filters'), 'hook');

		$this->assertContains('plugins_loaded', $actions);
		$this->assertContains('admin_init', $actions);
		$this->assertContains('http_api_debug', $actions);
		$this->assertContains('pre_http_request', $filters);
		$this->assertContains('body_class', $filters);
		$this->assertContains('admin_body_class', $filters);
	}

	public function testPluginsLoadedRegistersAjaxHooksAndFatalMailer(): void {
		$this->refreshOptions(['enabled' => 1, 'fatal_email_enabled' => 1]);
		$GLOBALS['gdc_test_state']['doing_ajax'] = true;

		$this->plugin()->plugins_loaded();

		$actions = array_column($this->state('actions'), 'hook');

		foreach (['wp_ajax_gdc_log_status', 'wp_ajax_gdc_cron_sources', 'wp_ajax_gdc_transient_delete', 'wp_ajax_gdc_http_log_clear', 'wp_ajax_gdc_cron_log_clear'] as $hook) {
			$this->assertContains($hook, $actions);
		}
	}

	public function testEarlyBodyClassFilterReRegistersBodyFilters(): void {
		$this->plugin()->early_body_class_filter();

		$filters = array_column($this->state('filters'), 'hook');

		$this->assertContains('body_class', $filters);
		$this->assertContains('admin_body_class', $filters);
		$this->assertNotEmpty($this->state('removed_filters'));
	}

	public function testOnWpLoadedDoesNothingWhenPluginIsDisabled(): void {
		$this->refreshOptions(['enabled' => 0]);

		$this->plugin()->on_wp_loaded();

		$this->assertSame([], $this->state('filters'));
	}

	public function testOnRequestContextReadyDoesNothingWhenPluginIsDisabled(): void {
		$this->refreshOptions(['enabled' => 0]);

		$this->plugin()->on_request_context_ready();

		$this->assertSame([], $this->state('inline_styles'));
	}

	public function testCurrentSuppressMaskIsZeroWhenPluginIsDisabled(): void {
		$this->refreshOptions(['enabled' => 0]);

		$this->assertSame(0, $this->invokePrivate('current_suppress_mask'));
	}

	public function testApplyDisplaySettingsForcesOffInApiContext(): void {
		$GLOBALS['gdc_test_state']['doing_ajax'] = true;

		$this->invokePrivate('apply_display_settings', [[
			'enabled'              => 1,
			'force_in_api_contexts' => 0,
			'display_errors_mode'   => 'on',
		]]);

		$this->assertSame('0', ini_get('display_errors'));
	}

	public function testMigrateLegacyOptionsReturnsWhenCurrentOptionExists(): void {
		$GLOBALS['gdc_test_state']['options']['globus_debug_control_options'] = ['enabled' => 1];
		$GLOBALS['gdc_test_state']['options']['gdc_options'] = ['enabled' => 0];

		$this->plugin()->migrate_legacy_options();

		$this->assertSame(['enabled' => 1], $GLOBALS['gdc_test_state']['options']['globus_debug_control_options']);
	}

	public function testMigrateLegacyOptionsIgnoresNonArrayLegacyValue(): void {
		unset($GLOBALS['gdc_test_state']['options']['globus_debug_control_options']);
		$GLOBALS['gdc_test_state']['options']['gdc_options'] = 'not-an-array';

		$this->plugin()->migrate_legacy_options();

		$this->assertArrayNotHasKey('globus_debug_control_options', $GLOBALS['gdc_test_state']['options']);
	}

	public function testAddSettingsPageRegistersPage(): void {
		$this->plugin()->add_settings_page();

		$pages = $this->state('menu_pages');
		$slugs = array_column($pages, 'menu_slug');
		$this->assertContains('globus-debug-control', $slugs);
	}

	public function testAddSettingsPageRegistersSingleMenuItem(): void {
		$this->plugin()->add_settings_page();

		$submenus = $this->state('submenu_pages');
		$this->assertCount(0, $submenus);

		$pages = $this->state('menu_pages');
		$this->assertCount(1, $pages);
		$this->assertSame('dashicons-editor-code', $pages[0]['icon_url']);
	}

	public function testModuleUrlUsesSharedPage(): void {
		$log_url = \GDC_UI::module_url('log');

		$this->assertStringContainsString('page=globus-debug-control', $log_url);
		$this->assertStringContainsString('tab=log', $log_url);
		$this->assertStringNotContainsString('tab=', \GDC_UI::module_url('overview'));
	}

	public function testCurrentModuleReadsTabArgument(): void {
		$_GET['page'] = 'globus-debug-control';
		$_GET['tab']  = 'cron';

		$this->assertSame('cron', \GDC_UI::current_module());

		$_GET['tab'] = 'not-a-module';
		$this->assertSame('overview', \GDC_UI::current_module());

		unset($_GET['page'], $_GET['tab']);
	}

	public function testRenderSettingsPageRendersShellAndSettingsModule(): void {
		$this->refreshOptions(['enabled' => 1]);
		$_GET['page'] = 'gdc-settings';

		ob_start();
		$this->plugin()->render_settings_page();
		$html = ob_get_clean();

		unset($_GET['page']);

		$this->assertStringContainsString('gdc-app', $html);
		$this->assertStringContainsString('gdc-snav', $html);
		$this->assertStringContainsString('gdc-settings-layout', $html);
		$this->assertStringContainsString('[enabled]', $html);
		$this->assertStringContainsString('gdc-switch-track', $html);
	}

	public function testRenderHeaderShowsPluginNameNextToLogo(): void {
		ob_start();
		$this->plugin()->render_settings_page();
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/gdc-logo-text">GLOBUS Debug Control</', $html );
	}

	public function testRenderSettingsPageDefaultsToOverview(): void {
		$this->refreshOptions(['enabled' => 1]);

		ob_start();
		$this->plugin()->render_settings_page();
		$html = ob_get_clean();

		$this->assertStringContainsString('data-page="overview"', $html);
		$this->assertStringContainsString('gdc-health', $html);
		$this->assertStringContainsString('data-gdc-ajax-toggle', $html);
	}

	public function testAdminEnqueueSettingsAssetsDoesNothingOnWrongHook(): void {
		$this->plugin()->admin_enqueue_settings_assets('edit.php');

		$this->assertEmpty($this->state('enqueued_styles'));
	}

	public function testAdminEnqueueSettingsAssetsEnqueuesOnCorrectHook(): void {
		$this->plugin()->admin_enqueue_settings_assets('toplevel_page_globus-debug-control');

		$this->assertContains('gdc-ui', $this->state('enqueued_styles'));
		$scripts = array_column($this->state('enqueued_scripts'), 'handle');
		$this->assertContains('gdc-admin', $scripts);
	}

	public function testAdminEnqueueSettingsAssetsEnqueuesOnModulePages(): void {
		$this->plugin()->add_settings_page();

		$this->plugin()->admin_enqueue_settings_assets('toplevel_page_globus-debug-control');

		$this->assertContains('gdc-ui', $this->state('enqueued_styles'));
	}

	public function testRenderSettingsPageDispatchesModuleByPageSlug(): void {
		$_GET['page'] = 'gdc-constants';

		ob_start();
		$this->plugin()->render_settings_page();
		$html = ob_get_clean();

		unset($_GET['page']);

		$this->assertStringContainsString('gdc-constants-table', $html);
		$this->assertStringContainsString('Constants', $html);
	}

	public function testAdminEnqueueSettingsAssetsSkipsUnknownModulePage(): void {
		$this->plugin()->admin_enqueue_settings_assets('globus-debug-control_page_other-plugin');

		$this->assertEmpty($this->state('enqueued_styles'));
	}

	public function testAdminEnqueueDashboardAssetsSkipsOtherScreens(): void {
		$this->plugin()->admin_enqueue_dashboard_assets('edit.php');

		$this->assertEmpty($this->state('enqueued_styles'));
	}

	public function testAdminEnqueueDashboardAssetsLoadsStylesOnDashboard(): void {
		$this->plugin()->admin_enqueue_dashboard_assets('index.php');

		$this->assertContains('gdc-ui', $this->state('enqueued_styles'));
		$this->assertContains('gdc-components', $this->state('enqueued_styles'));
	}

	public function testAdminEnqueueSettingsAssetsEmitsEveryStatusToast(): void {
		$_GET['page'] = 'globus-debug-control';
		$_GET['tab']  = 'log';

		$flags = array(
			'settings-updated',
			'gdc_cfg_saved',
			'gdc_cfg_restored',
			'gdc_settings_imported',
			'gdc_settings_import_error',
			'gdc_debug_enabled',
			'cleared',
			'gdc_clear_error',
			'gdc_onboarding_hidden',
		);

		foreach ($flags as $flag) {
			$_GET[$flag] = '1';
		}

		foreach (array('backup', 'restore', 'nowrite') as $error) {
			$_GET['gdc_cfg_error'] = $error;

			$this->plugin()->admin_enqueue_settings_assets('toplevel_page_globus-debug-control');
		}

		$inline = implode("\n", array_column($this->state('inline_scripts'), 'data'));
		$this->assertGreaterThanOrEqual(9, substr_count($inline, 'window.gdcToast('));
		$this->assertStringContainsString('Could not create a wp-config.php backup', $inline);
		$this->assertStringContainsString('Could not restore the wp-config.php backup', $inline);
		$this->assertStringContainsString('wp-config.php is not writable', $inline);
		$this->assertStringContainsString('Setup guide hidden.', $inline);

		unset($_GET['page'], $_GET['tab'], $_GET['gdc_cfg_error']);
		foreach ($flags as $flag) {
			unset($_GET[$flag]);
		}
	}

	public function testAdminEnqueuePhpErrorAssetsDoesNothingWhenDisabled(): void {
		$this->refreshOptions(['enabled' => 0, 'remove_php_error_bodyclass' => 1]);

		$this->plugin()->admin_enqueue_php_error_assets();

		$this->assertEmpty($this->state('inline_styles'));
	}

	public function testAdminEnqueuePhpErrorAssetsAddsStyleWhenEnabled(): void {
		$this->refreshOptions(['enabled' => 1, 'remove_php_error_bodyclass' => 1]);

		$this->plugin()->admin_enqueue_php_error_assets();

		$this->assertNotEmpty($this->state('inline_styles'));
	}

	public function testPluginsLoadedDoesNotRegisterEnableWpDebugModeChecksFilter(): void {
		$this->refreshOptions(['enabled' => 1]);

		$this->plugin()->plugins_loaded();

		$hooks = array_column($this->state('filters'), 'hook');
		$this->assertNotContains('enable_wp_debug_mode_checks', $hooks);
	}

	public function testOnWpLoadedDoesNotRegisterEnableWpDebugModeChecksFilter(): void {
		$this->refreshOptions(['enabled' => 1]);

		$this->plugin()->on_wp_loaded();
		restore_error_handler();

		$hooks = array_column($this->state('filters'), 'hook');
		$this->assertNotContains('enable_wp_debug_mode_checks', $hooks);
	}

	public function testFrontendEnqueuePhpErrorAssetsUsesOwnScriptHandle(): void {
		$this->refreshOptions(['enabled' => 1, 'remove_php_error_bodyclass' => 1]);

		$this->plugin()->frontend_enqueue_php_error_assets();

		$script_handles = array_column($this->state('inline_scripts'), 'handle');
		$this->assertContains('gdc-php-error', $script_handles);
		$this->assertNotContains('jquery', $script_handles, 'inline script must not depend on the theme loading jQuery');
	}

	public function testFrontendEnqueuePhpErrorAssetsRegistersOwnScript(): void {
		$this->refreshOptions(['enabled' => 1, 'remove_php_error_bodyclass' => 1]);

		$this->plugin()->frontend_enqueue_php_error_assets();

		$handles = array_column($this->state('registered_scripts'), 'handle');
		$this->assertContains('gdc-php-error', $handles);
	}

	public function testCaptureFatalErrorStoresFatalPayload(): void {
		$this->plugin()->capture_fatal_error([
			'type'    => E_ERROR,
			'message' => 'Call to undefined function foo()',
			'file'    => '/srv/www/wp-content/plugins/x/x.php',
			'line'    => 42,
		]);

		$stored = $this->state('updated_options')['gdc_last_fatal'] ?? null;
		$this->assertNotNull($stored);
		$this->assertSame('Call to undefined function foo()', $stored['message']);
		$this->assertSame(42, $stored['line']);
	}

	public function testCaptureFatalErrorStoresParseError(): void {
		$this->plugin()->capture_fatal_error([
			'type'    => E_PARSE,
			'message' => 'syntax error',
			'file'    => '/srv/www/wp-content/plugins/x/x.php',
			'line'    => 1,
		]);

		$this->assertArrayHasKey('gdc_last_fatal', $this->state('updated_options'));
	}

	public function testCaptureFatalErrorIgnoresNonFatalTypes(): void {
		$this->plugin()->capture_fatal_error([
			'type'    => E_NOTICE,
			'message' => 'Undefined variable',
			'file'    => '/srv/www/x.php',
			'line'    => 1,
		]);

		$this->assertArrayNotHasKey('gdc_last_fatal', $this->state('updated_options'));
	}

	public function testCaptureFatalErrorDoesNothingWithoutPayload(): void {
		$this->plugin()->capture_fatal_error();

		$this->assertArrayNotHasKey('gdc_last_fatal', $this->state('updated_options'));
	}

	public function testCaptureFatalEmailIgnoresNonFatalLastError(): void {
		@trigger_error('gdc nonfatal test', E_USER_NOTICE);

		$this->plugin()->capture_fatal_email();

		$this->assertEmpty($this->state('mails'));
	}

	public function testCaptureFatalErrorResetsNonArrayHistory(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_fatal_history'] = 'not-an-array';

		$this->plugin()->capture_fatal_error([
			'type'    => E_ERROR,
			'message' => 'Fatal for history reset',
			'file'    => '/srv/www/x.php',
			'line'    => 1,
		]);

		$history = $GLOBALS['gdc_test_state']['options']['gdc_fatal_history'];
		$this->assertIsArray($history);
		$this->assertSame('Fatal for history reset', $history[0]['message']);
	}

	public function testManageCapabilityDefaultsToManageOptions(): void {
		$this->assertSame('manage_options', \Globus_Debug_Control::manage_capability());
	}

	public function testManageCapabilityHonorsFilterOverride(): void {
		$GLOBALS['gdc_test_state']['filter_overrides']['gdc_manage_capability'] = 'edit_posts';

		$this->assertSame('edit_posts', \Globus_Debug_Control::manage_capability('cron'));
	}

	public function testAddDashboardWidgetsRegistersWidget(): void {
		$this->plugin()->add_dashboard_widgets();

		$widgets = $this->state('dashboard_widgets');
		$this->assertCount(1, $widgets);
		$this->assertSame('gdc_recent_errors', $widgets[0]['widget_id']);
	}

	public function testAddDashboardWidgetsRequiresCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		$this->plugin()->add_dashboard_widgets();

		$this->assertSame([], $this->state('dashboard_widgets'));
	}

	public function testRenderDashboardWidgetShowsFatalError(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_last_fatal'] = [
			'ts'      => time(),
			'message' => 'Out of memory',
			'file'    => '/srv/www/x.php',
			'line'    => 5,
		];

		ob_start();
		$this->plugin()->render_dashboard_widget();
		$html = ob_get_clean();

		$this->assertStringContainsString('Out of memory', $html);
		$this->assertStringContainsString('page=globus-debug-control', $html);
		$this->assertStringContainsString('tab=log', $html);
	}

	public function testRenderDashboardWidgetShowsNothingWhenNoFatal(): void {
		ob_start();
		$this->plugin()->render_dashboard_widget();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-dashboard', $html);
		$this->assertStringNotContainsString('gdc-last-fatal', $html);
	}

	public function testRenderDashboardWidgetShowsLogSizeChip(): void {
		$path = $this->runtimePath('wp-content/dashboard-widget.log');
		file_put_contents($path, str_repeat('x', 2048));
		$this->refreshOptions(['enabled' => 1, 'log_path' => $path]);

		ob_start();
		$this->plugin()->render_dashboard_widget();
		$html = ob_get_clean();

		$this->assertStringContainsString('2048 B', $html);
	}

	public function testRenderDashboardWidgetWarnsWhenCaptureIsOff(): void {
		ob_start();
		$this->plugin()->render_dashboard_widget();
		$html = ob_get_clean();

		$this->assertStringContainsString('Error capture is off', $html);
		$this->assertStringContainsString('gdc_quick_debug', $html);
		$this->assertStringContainsString('value="overview"', $html);
		$this->assertStringNotContainsString('No fatal errors recorded.', $html);
	}

	public function testRenderDashboardWidgetShowsCleanStateWhenCaptureIsOn(): void {
		$this->refreshOptions(['enabled' => 1, 'log_enabled' => 1]);

		ob_start();
		$this->plugin()->render_dashboard_widget();
		$html = ob_get_clean();

		$this->assertStringContainsString('No fatal errors recorded.', $html);
		$this->assertStringNotContainsString('Error capture is off', $html);
	}

	public function testRenderDashboardWidgetShowsNewLineCount(): void {
		$path = $this->runtimePath('wp-content/dashboard-new.log');
		file_put_contents($path, "line one\nline two\n");
		$this->refreshOptions(['enabled' => 1, 'log_enabled' => 1, 'log_path' => $path]);
		$GLOBALS['gdc_test_state']['user_meta'][1]['gdc_log_seen_size'] = 0;

		ob_start();
		$this->plugin()->render_dashboard_widget();
		$html = ob_get_clean();

		$this->assertStringContainsString('2 new lines since your last visit', $html);
	}

	public function testRenderDashboardWidgetUsesSingularNewLineLabel(): void {
		$path = $this->runtimePath('wp-content/dashboard-one.log');
		file_put_contents($path, "line one\n");
		$this->refreshOptions(['enabled' => 1, 'log_enabled' => 1, 'log_path' => $path]);
		$GLOBALS['gdc_test_state']['user_meta'][1]['gdc_log_seen_size'] = 0;

		ob_start();
		$this->plugin()->render_dashboard_widget();
		$html = ob_get_clean();

		$this->assertStringContainsString('1 new line since your last visit', $html);
	}

	public function testHandleModuleActionsRunsWithoutError(): void {
		$_POST = [];
		$_GET  = [];

		$this->plugin()->handle_module_actions();

		$this->assertArrayNotHasKey('json_response', $this->state());
		$this->assertSame([], $this->state('deleted_options'));
	}

	public function testResolveLogPathReturnsEmptyWhenNoConfig(): void {
		$path = $this->invokePrivate('resolve_log_path', [['log_path' => '']]);

		$this->assertSame('', $path);
	}

	public function testDisabledLoggingTurnsOffErrorsAndRedirectsErrorLog(): void {
		$opts = $this->refreshOptions([
			'enabled' => 1,
			'log_enabled' => 0,
		]);

		$original_log_errors = ini_get('log_errors');
		$original_error_log  = ini_get('error_log');

		try {
			$this->invokePrivate('apply_log_settings', [$opts]);

			$this->assertSame('0', ini_get('log_errors'));
			$this->assertSame('Windows' === PHP_OS_FAMILY ? 'NUL' : '/dev/null', ini_get('error_log'));
		} finally {
			ini_set('log_errors', false === $original_log_errors ? '' : $original_log_errors);
			ini_set('error_log', false === $original_error_log ? '' : $original_error_log);
		}
	}

	public function testResolveLogPathRejectsParentTraversal(): void {
		$path = $this->invokePrivate('resolve_log_path', [['log_path' => '../wp-config.php']]);

		$this->assertSame('', $path);
	}

	public function testResolveLogPathRejectsNestedParentTraversal(): void {
		$path = $this->invokePrivate('resolve_log_path', [['log_path' => 'logs/../../wp-config.php']]);

		$this->assertSame('', $path);
	}

	public function testResolveLogPathRejectsAbsoluteTraversal(): void {
		$path = $this->invokePrivate('resolve_log_path', [['log_path' => '/etc/passwd/../shadow']]);

		$this->assertSame('', $path);
	}

	public function testSanitizeOptionsRejectsParentTraversalInLogPath(): void {
		$options = $this->plugin()->sanitize_options([
			'log_path' => '../../wp-config.php',
		]);

		$this->assertSame('', $options['log_path']);
	}

	public function testGetLogPathFallsBackToDefaultWhenPathRejected(): void {
		$this->refreshOptions(['log_path' => '../wp-config.php']);

		$this->assertSame(
			str_replace('\\', '/', WP_CONTENT_DIR . '/debug.log'),
			str_replace('\\', '/', \GDC_Log_Viewer::get_log_path())
		);
	}

	public function testSanitizeOptionsMuDropinInstallsDropin(): void {
		$this->plugin()->update_options(['enabled' => 1, 'install_mu_dropin' => true]);

		$this->assertTrue($this->plugin()->is_mu_dropin_installed());
	}

	public function testSanitizeOptionsMuDropinRemovesWhenUnchecked(): void {
		$this->plugin()->update_options(['enabled' => 1, 'install_mu_dropin' => true]);
		$this->assertTrue($this->plugin()->is_mu_dropin_installed());

		$this->plugin()->update_options(['install_mu_dropin' => false]);

		$this->assertFalse($this->plugin()->is_mu_dropin_installed());
	}

	public function testIsMuDropinInstalledCachesResultWithinRequest(): void {
		$this->plugin()->install_mu_dropin();

		// Simulate a fresh filesystem layer for each check.
		$GLOBALS['wp_filesystem'] = null;
		$base                     = $GLOBALS['gdc_test_state']['wp_filesystem_calls'];

		$this->assertTrue($this->plugin()->is_mu_dropin_installed());
		$GLOBALS['wp_filesystem'] = null;

		$this->assertTrue($this->plugin()->is_mu_dropin_installed());
		$this->assertSame($base + 1, $GLOBALS['gdc_test_state']['wp_filesystem_calls']);
	}

	public function testIsMuDropinInstalledCacheInvalidatesAfterReinstall(): void {
		$this->plugin()->install_mu_dropin();
		$this->assertTrue($this->plugin()->is_mu_dropin_installed());

		$this->plugin()->remove_mu_dropin();
		$this->assertFalse($this->plugin()->is_mu_dropin_installed());
	}

	public function testIsMuDropinInstalledNoFatalWhenFilesystemFailsAndFileMissing(): void {
		$GLOBALS['gdc_test_state']['wp_filesystem_fail'] = true;

		$this->assertFalse($this->plugin()->is_mu_dropin_installed());
	}

	public function testIsMuDropinInstalledFallsBackToDirectReadWhenFilesystemFails(): void {
		$path = WPMU_PLUGIN_DIR . '/gdc-early-loader.php';
		file_put_contents($path, "<?php\n/* GLOBUS Debug Control - Early Loader */\n");
		$GLOBALS['gdc_test_state']['wp_filesystem_fail'] = true;

		$this->assertTrue($this->plugin()->is_mu_dropin_installed());
	}

	public function testInstallMuDropinFallsBackToDirectWriteWhenFilesystemFails(): void {
		$GLOBALS['gdc_test_state']['wp_filesystem_fail'] = true;

		$this->assertTrue($this->plugin()->install_mu_dropin());

		$path = str_replace('\\', '/', WPMU_PLUGIN_DIR . '/gdc-early-loader.php');
		$this->assertFileExists($path);
		$this->assertStringContainsString('GLOBUS Debug Control - Early Loader', (string) file_get_contents($path));
	}

	public function testRemoveMuDropinFallsBackToDirectDeleteWhenFilesystemFails(): void {
		$path = str_replace('\\', '/', WPMU_PLUGIN_DIR . '/gdc-early-loader.php');
		$this->plugin()->install_mu_dropin();
		$this->assertFileExists($path);
		$GLOBALS['gdc_test_state']['wp_filesystem_fail'] = true;

		$this->assertTrue($this->plugin()->remove_mu_dropin());
		$this->assertFileDoesNotExist($path);
	}

	public function testInstallMuDropinDetectsForeignFileViaFallbackWhenFilesystemFails(): void {
		$path = WPMU_PLUGIN_DIR . '/gdc-early-loader.php';
		file_put_contents($path, "<?php\n// foreign dropin\n");
		$GLOBALS['gdc_test_state']['wp_filesystem_fail'] = true;

		$this->assertFalse($this->plugin()->install_mu_dropin());
		$this->assertSame("<?php\n// foreign dropin\n", (string) file_get_contents($path));
	}

	// -----------------------------------------------------------------------
	// Log path allowlist
	// -----------------------------------------------------------------------

	public function testLogPathAllowsAbsolutePathInsideWpContent(): void {
		$path = str_replace('\\', '/', WP_CONTENT_DIR . '/logs/custom.log');

		$this->assertSame($path, $this->plugin()->sanitize_options(['log_path' => $path])['log_path']);
	}

	public function testLogPathRejectsAbsolutePathOutsideWpContent(): void {
		$this->assertSame('', $this->plugin()->sanitize_options(['log_path' => '/var/www/wp-config.php'])['log_path']);
		$this->assertSame('', $this->plugin()->sanitize_options(['log_path' => 'C:/site/wp-config.php'])['log_path']);
	}

	public function testLogPathRejectsNonLogExtension(): void {
		$this->assertSame('', $this->plugin()->sanitize_options(['log_path' => 'custom/debug.txt'])['log_path']);
	}

	public function testLogPathKeepsSafeRelativePath(): void {
		$this->assertSame('custom/debug.log', $this->plugin()->sanitize_options(['log_path' => 'custom/debug.log'])['log_path']);
	}

	public function testResolveLogPathRejectsAbsoluteOutsideWpContent(): void {
		$this->assertSame('', $this->plugin()->resolve_log_path(['log_path' => '/etc/passwd.log']));
	}

	// -----------------------------------------------------------------------
	// WP_DEBUG gating and context re-application
	// -----------------------------------------------------------------------

	public function testApplyLogSettingsDoesNothingWhenWpDebugIsOff(): void {
		$opts = $this->refreshOptions(['enabled' => 1, 'log_enabled' => 1]);
		$original_log_errors = ini_get('log_errors');
		$original_error_log  = ini_get('error_log');

		try {
			$this->invokePrivate('apply_log_settings', [$opts, false]);

			$this->assertSame($original_log_errors, ini_get('log_errors'));
			$this->assertSame($original_error_log, ini_get('error_log'));
		} finally {
			ini_set('log_errors', false === $original_log_errors ? '' : $original_log_errors);
			ini_set('error_log', false === $original_error_log ? '' : $original_error_log);
		}
	}

	public function testContextReadyHooksAreRegistered(): void {
		$this->plugin()->plugins_loaded();
		$hooks = array_column($this->state('actions'), 'hook');

		$this->assertContains('parse_request', $hooks);
		$this->assertContains('rest_api_init', $hooks);
	}

	public function testOnRequestContextReadyAppliesDisplayAndLogSettings(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'log_enabled'         => 0,
			'display_errors_mode' => 'off',
		]);

		$log_errors       = ini_get('log_errors');
		$display_errors   = ini_get('display_errors');

		try {
			$this->plugin()->on_request_context_ready();

			$this->assertSame('0', ini_get('log_errors'));
			$this->assertSame('0', ini_get('display_errors'));
		} finally {
			ini_set('log_errors', false === $log_errors ? '' : $log_errors);
			ini_set('display_errors', false === $display_errors ? '' : $display_errors);
			ini_set('error_log', '');
		}
	}

	// -----------------------------------------------------------------------
	// Settings capability, toggle handler, option side effects
	// -----------------------------------------------------------------------

	public function testOptionPageCapabilityUsesFilter(): void {
		$GLOBALS['gdc_test_state']['filter_overrides']['gdc_manage_capability'] = 'edit_posts';

		$this->assertSame('edit_posts', $this->plugin()->option_page_capability());
	}

	public function testRegisterSettingsRegistersCapabilityFilter(): void {
		$this->plugin()->register_settings();
		$filters = array_column($this->state('filters'), 'hook');

		$this->assertContains('option_page_capability_globus_debug_control', $filters);
	}

	public function testAjaxToggleSettingRefreshesCacheAndSanitises(): void {
		$this->refreshOptions(['enabled' => 0, 'log_enabled' => 1]);
		$_POST['_ajax_nonce'] = 'test_nonce';
		$_POST['key']         = 'enabled';
		$_POST['value']       = '1';

		try {
			$this->plugin()->ajax_toggle_setting();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$this->assertSame(1, $this->plugin()->get_options()['enabled']);
		$this->assertSame(1, $GLOBALS['gdc_test_state']['json_response']['data']['value']);
	}

	public function testResetOptionsDisablesHttpCapture(): void {
		\GDC_Http_Log::set_capturing(true);

		$this->plugin()->reset_options();

		$this->assertFalse(\GDC_Http_Log::is_capturing());
	}

	public function testResetOptionsDisablesCronRunCapture(): void {
		\GDC_Cron_Log::set_capturing(true);

		$this->plugin()->reset_options();

		$this->assertFalse(\GDC_Cron_Log::is_capturing());
	}

	public function testCronRunCaptureRegistersTheCronTracer(): void {
		$this->refreshOptions(['enabled' => 1]);
		$GLOBALS['gdc_test_state']['options']['gdc_cron_log_capturing'] = 1;

		$class       = new \ReflectionClass(\Globus_Debug_Control::class);
		$instance    = $class->newInstanceWithoutConstructor();
		$constructor = $class->getConstructor();
		$constructor->invoke($instance);

		$initCallbacks = array_column(
			array_filter(
				$this->state('actions'),
				static function (array $action): bool {
					return 'init' === $action['hook'];
				}
			),
			'callback'
		);

		$this->assertContains([\GDC_Cron_Log::class, 'maybe_trace'], $initCallbacks);
	}

	public function testResetOptionsKeepsPluginDisabled(): void {
		$this->refreshOptions([
			'enabled'         => 0,
			'suppress_notices' => 0,
		]);

		$options = $this->plugin()->reset_options();

		$this->assertSame(0, $options['enabled'], 'reset must not silently enable error filtering');
		$this->assertSame(1, $options['suppress_notices']);
	}

	public function testSanitizeOptionsHasNoDropinSideEffects(): void {
		$this->plugin()->sanitize_options(['enabled' => '1', 'install_mu_dropin' => '1']);

		$this->assertFalse($this->plugin()->is_mu_dropin_installed());
	}

	public function testGetOptionsDoesNotWriteDuringMigrationLookup(): void {
		unset($GLOBALS['gdc_test_state']['options']['globus_debug_control_options']);
		$GLOBALS['gdc_test_state']['options']['gdc_options'] = ['enabled' => 1];

		$this->plugin()->get_options(true);

		$this->assertArrayNotHasKey('globus_debug_control_options', $this->state('updated_options'));
	}

	public function testMigrateLegacyOptionsCopiesAndDeletesLegacyKey(): void {
		unset($GLOBALS['gdc_test_state']['options']['globus_debug_control_options']);
		$GLOBALS['gdc_test_state']['options']['gdc_options'] = ['enabled' => 1];

		$this->plugin()->migrate_legacy_options();

		$this->assertSame(['enabled' => 1], $this->state('updated_options')['globus_debug_control_options']);
		$this->assertContains('gdc_options', $this->state('deleted_options'));
	}

	public function testMaybeUpgradeMuDropinReflectsFailedInstallInOption(): void {
		$path = WPMU_PLUGIN_DIR . '/gdc-early-loader.php';
		file_put_contents($path, "<?php\n// foreign dropin\n");
		$this->refreshOptions( [ 'enabled' => 1, 'install_mu_dropin' => 1 ] );

		$this->plugin()->maybe_upgrade_mu_dropin();

		$saved = $GLOBALS['gdc_test_state']['options']['globus_debug_control_options'];
		$this->assertSame(0, (int) $saved['install_mu_dropin']);
	}

	public function testMaybeUpgradeMuDropinRegeneratesCorruptedOwnedFile(): void {
		$this->plugin()->install_mu_dropin();
		$path = WPMU_PLUGIN_DIR . '/gdc-early-loader.php';
		file_put_contents($path, "<?php\n/* GLOBUS Debug Control */\n// broken\n");
		$this->refreshOptions( [ 'enabled' => 1, 'install_mu_dropin' => 1 ] );

		$this->plugin()->maybe_upgrade_mu_dropin();

		$content = (string) file_get_contents($path);
		$this->assertStringContainsString('Early Loader', $content);
		$this->assertStringContainsString('WP_DEBUG', $content);
	}

	public function testMaybeUpgradeMuDropinAcceptsAdminInitArgument(): void {
		$this->refreshOptions( [ 'enabled' => 1, 'install_mu_dropin' => 0 ] );

		// admin_init passes an empty string as the first argument to callbacks
		// registered with the default accepted_args count.
		call_user_func_array( array( $this->plugin(), 'maybe_upgrade_mu_dropin' ), array( '' ) );

		$this->assertTrue( true );
	}

	public function testIconSpriteContainsChevronsDownUp(): void {
		ob_start();
		\GDC_UI::sprite();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-i-chevrons-down-up', $html);
	}

	public function testSettingsTabHasSinglePrimaryButton(): void {
		$content = (string) file_get_contents( GDC_INCLUDES . '/ui/partials/settings-tab.php' );

		$this->assertSame( 1, substr_count( $content, 'gdc-btn--pri' ) );
	}

	public function testGeneratedDropinMirrorsWpDebugGateAndLogPath(): void {
		$method = new \ReflectionMethod( \Globus_Debug_Control::class, 'generate_mu_content' );
		$code   = (string) $method->invoke( $this->plugin() );

		$this->assertStringContainsString( "! defined( 'WP_DEBUG' )", $code );
		$this->assertStringContainsString( 'error_log', $code );
		$this->assertStringContainsString( 'register_shutdown_function', $code );
		$this->assertStringContainsString( 'display_errors', $code );
	}

	public function testMaybeRedirectLegacyUrlSendsLegacyModuleToNewPage(): void {
		$GLOBALS['pagenow'] = 'admin.php';
		$GLOBALS['gdc_test_state']['is_admin'] = true;
		$_GET['page'] = 'gdc-log';

		try {
			$this->plugin()->maybe_redirect_legacy_url();
		} catch ( \GDC_Test_RedirectException $e ) {
			$this->assertStringContainsString( 'page=globus-debug-control', $e->location );
			$this->assertStringContainsString( 'tab=log', $e->location );
			return;
		}

		$this->fail( 'Expected a redirect.' );
	}

	public function testMaybeRedirectLegacyUrlIgnoresFrontEndRequests(): void {
		$GLOBALS['pagenow'] = 'admin.php';
		$GLOBALS['gdc_test_state']['is_admin'] = false;
		$_GET['page'] = 'gdc-log';

		$this->plugin()->maybe_redirect_legacy_url();

		$this->assertArrayNotHasKey('redirected_to', $this->state());
		unset($_GET['page']);
	}

	public function testMaybeRedirectLegacyUrlIgnoresRequestsWithoutPage(): void {
		$GLOBALS['pagenow'] = 'admin.php';
		$GLOBALS['gdc_test_state']['is_admin'] = true;

		$this->plugin()->maybe_redirect_legacy_url();

		$this->assertArrayNotHasKey('redirected_to', $this->state());
	}

	public function testMaybeRedirectLegacyUrlSkipsUsersWithoutCapability(): void {
		$GLOBALS['pagenow'] = 'admin.php';
		$GLOBALS['gdc_test_state']['is_admin'] = true;
		$GLOBALS['gdc_test_state']['current_user_can'] = false;
		$_GET['page'] = 'gdc-log';

		$this->plugin()->maybe_redirect_legacy_url();

		$this->assertArrayNotHasKey('redirected_to', $this->state());
		unset($_GET['page']);
	}

	public function testMaybeRedirectLegacyUrlPreservesLogPage(): void {
		$GLOBALS['pagenow'] = 'admin.php';
		$GLOBALS['gdc_test_state']['is_admin'] = true;
		$_GET['page']    = 'gdc-log';
		$_GET['logpage'] = '3';

		try {
			$this->plugin()->maybe_redirect_legacy_url();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('tab=log', $e->location);
			$this->assertStringContainsString('logpage=3', $e->location);
			unset($_GET['page'], $_GET['logpage']);
			return;
		}

		$this->fail('Expected a redirect.');
	}

	public function testMaybeRedirectLegacySettingsTabKeepsValidModule(): void {
		$GLOBALS['pagenow'] = 'options-general.php';
		$GLOBALS['gdc_test_state']['is_admin'] = true;
		$_GET['page'] = 'globus-debug-control';
		$_GET['tab']  = 'cron';

		try {
			$this->plugin()->maybe_redirect_legacy_url();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('tab=cron', $e->location);
			unset($_GET['page'], $_GET['tab']);
			return;
		}

		$this->fail('Expected a redirect.');
	}

	public function testMaybeRedirectLegacySettingsFallsBackToOverview(): void {
		$GLOBALS['pagenow'] = 'options-general.php';
		$GLOBALS['gdc_test_state']['is_admin'] = true;
		$_GET['page'] = 'globus-debug-control';
		$_GET['tab']  = 'unknown-module';

		try {
			$this->plugin()->maybe_redirect_legacy_url();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringNotContainsString('tab=', $e->location);
			unset($_GET['page'], $_GET['tab']);
			return;
		}

		$this->fail('Expected a redirect.');
	}

	public function testMaybeRedirectLegacyUrlIgnoresUnknownPages(): void {
		$GLOBALS['pagenow'] = 'admin.php';
		$GLOBALS['gdc_test_state']['is_admin'] = true;
		$_GET['page'] = 'some-other-plugin';

		$this->plugin()->maybe_redirect_legacy_url();

		$this->assertArrayNotHasKey('redirected_to', $this->state());
		unset($_GET['page']);
	}

	public function testEnsureLogWritableCreatesFile(): void {
		$path = $this->runtimePath( 'wp-content/new-dir/debug.log' );

		$this->assertTrue( $this->invokePrivate( 'ensure_log_writable', [ $path ] ) );
		$this->assertFileExists( $path );
	}

	public function testEnsureLogWritableFailsWhenParentIsAFile(): void {
		$blocker = $this->runtimePath( 'wp-content/blocker' );
		file_put_contents( $blocker, 'x' );

		$this->assertFalse( $this->invokePrivate( 'ensure_log_writable', [ $blocker . '/debug.log' ] ) );
	}

	public function testRotateLogIfNeededRenamesOversizedFile(): void {
		$path = $this->runtimePath( 'wp-content/big.log' );
		file_put_contents( $path, str_repeat( 'x', 1024 * 1024 + 10 ) );

		$this->invokePrivate( 'rotate_log_if_needed', [ $path, 1 ] );

		$backups = glob( $path . '.*.old' );
		$this->assertNotEmpty( $backups );
		$this->assertLessThan( 1024 * 1024 + 10, (int) filesize( $path ) );
	}

	public function testInstallErrorHandlerSwallowsSuppressedTypes(): void {
		$this->refreshOptions( [
			'enabled'           => 1,
			'suppress_notices'  => 1,
			'suppress_warnings' => 0,
		] );

		$seen = [];
		set_error_handler(
			static function ( $errno ) use ( &$seen ) {
				$seen[] = $errno;
				return true;
			}
		);

		try {
			$this->invokePrivate( 'install_error_handler', [ $this->plugin()->get_options( true ) ] );

			trigger_error( 'suppressed notice', E_USER_NOTICE );
			$this->assertSame( [], $seen );

			trigger_error( 'delegated warning', E_USER_WARNING );
			$this->assertContains( E_USER_WARNING, $seen );
		} finally {
			restore_error_handler();
			restore_error_handler();
		}
	}

	public function testInstallErrorHandlerFollowsOptionsChangedInSameRequest(): void {
		$this->refreshOptions( [
			'enabled'          => 1,
			'suppress_notices' => 0,
		] );

		$seen = [];
		set_error_handler(
			static function ( $errno ) use ( &$seen ) {
				$seen[] = $errno;
				return true;
			}
		);

		try {
			$this->invokePrivate( 'install_error_handler', [ $this->plugin()->get_options( true ) ] );

			trigger_error( 'not suppressed yet', E_USER_NOTICE );
			$this->assertSame( [ E_USER_NOTICE ], $seen );

			$this->plugin()->update_options( [ 'suppress_notices' => 1 ] );

			trigger_error( 'suppressed after update', E_USER_NOTICE );
			$this->assertSame( [ E_USER_NOTICE ], $seen, 'the installed handler must read live options, not a stale mask' );
		} finally {
			restore_error_handler();
			restore_error_handler();
		}
	}
}

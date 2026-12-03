<?php
declare(strict_types=1);

namespace GDC\Tests;

final class AbilitiesTest extends WordPressTestCase {
	protected function setUp(): void {
		parent::setUp();
		\GDC_Abilities::register_categories();
		\GDC_Abilities::register();
	}

	/**
	 * @return array<string,mixed>
	 */
	private function ability(string $name): array {
		$abilities = $this->state('abilities');

		return $abilities[$name];
	}

	/**
	 * @return mixed
	 */
	private function execute(string $name, array $input = []) {
		$callback = $this->ability($name)['execute_callback'];

		return $callback($input);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function iniSnapshot(): array {
		return [
			'display_errors' => ini_get('display_errors'),
			'log_errors' => ini_get('log_errors'),
			'error_log' => ini_get('error_log'),
			'error_reporting' => error_reporting(),
		];
	}

	private function restoreIni(array $snapshot): void {
		if (false !== $snapshot['display_errors']) {
			ini_set('display_errors', $snapshot['display_errors']);
		}
		if (false !== $snapshot['log_errors']) {
			ini_set('log_errors', $snapshot['log_errors']);
		}
		if (false !== $snapshot['error_log']) {
			ini_set('error_log', $snapshot['error_log']);
		}
		error_reporting($snapshot['error_reporting']);
	}

	public function testCategoryAndAbilitiesAreRegisteredForMcp(): void {
		$categories = $this->state('ability_categories');
		$this->assertArrayHasKey('gdc-debug', $categories);

		$expected = [
			'gdc/get-schema',
			'gdc/get-options',
			'gdc/update-options',
			'gdc/reset-options',
			'gdc/get-log',
			'gdc/clear-log',
			'gdc/get-wp-config',
			'gdc/update-wp-config',
			'gdc/enable-debug-logging',
			'gdc/get-transients',
			'gdc/purge-expired-transients',
			'gdc/get-constants',
		];

		foreach ($expected as $name) {
			$ability = $this->ability($name);

			$this->assertSame('gdc-debug', $ability['category']);
			$this->assertTrue($ability['meta']['public']);
			$this->assertTrue($ability['meta']['mcp']['public']);
			$this->assertSame('tool', $ability['meta']['mcp']['type']);
			$this->assertTrue(($ability['permission_callback'])());
			$this->assertSame('object', $ability['input_schema']['type']);
		}
	}

	public function testSchemaCoversEveryPluginOption(): void {
		$result = $this->execute('gdc/get-schema');
		$options = $result['options'];

		$expected = [
			'enabled',
			'suppress_notices',
			'suppress_deprecated',
			'suppress_warnings',
			'suppress_strict',
			'display_errors_mode',
			'log_enabled',
			'log_path',
			'log_max_size_mb',
			'log_refresh_interval',
			'http_log_max_entries',
			'cron_log_max_entries',
			'fatal_history_days',
			'fatal_email_enabled',
			'fatal_email_recipient',
			'fatal_email_max_per_hour',
			'remove_php_error_bodyclass',
			'force_in_api_contexts',
			'install_mu_dropin',
		];

		$this->assertSame($expected, array_keys($options));

		foreach ($options as $definition) {
			$this->assertArrayHasKey('type', $definition);
			$this->assertArrayHasKey('default', $definition);
			$this->assertArrayHasKey('description', $definition);
		}

		$this->assertSame(['inherit', 'on', 'off'], $options['display_errors_mode']['enum']);
		$this->assertArrayHasKey('WP_DEBUG_LOG', $result['constants']);
		$this->assertCount(15, $result['abilities']);
	}

	public function testEveryPluginOptionCanBeChangedThroughAbility(): void {
		$cases = [
			['enabled', false, 0],
			['suppress_notices', false, 0],
			['suppress_deprecated', false, 0],
			['suppress_warnings', true, 1],
			['suppress_strict', false, 0],
			['display_errors_mode', 'off', 'off'],
			['log_enabled', false, 0],
			['log_path', 'logs/coverage.log', 'logs/coverage.log'],
			['log_max_size_mb', 42, 42],
			['log_refresh_interval', 3, 3],
			['http_log_max_entries', 250, 250],
			['cron_log_max_entries', 120, 120],
			['fatal_history_days', 7, 7],
			['fatal_email_enabled', true, 1],
			['fatal_email_recipient', 'dev@example.test', 'dev@example.test'],
			['fatal_email_max_per_hour', 3, 3],
			['remove_php_error_bodyclass', false, 0],
			['force_in_api_contexts', true, 1],
			['install_mu_dropin', true, 1],
		];

		$snapshot = $this->iniSnapshot();
		$this->refreshOptions(['enabled' => 1]);

		try {
			foreach ($cases as $case) {
				$result = $this->execute('gdc/update-options', [$case[0] => $case[1]]);

				$this->assertSame($case[2], $result['options'][$case[0]], 'Ability result: ' . $case[0]);
				$this->assertSame($case[2], $this->plugin()->get_options(true)[$case[0]], 'Persisted: ' . $case[0]);
			}
		} finally {
			$this->restoreIni($snapshot);
		}
	}

	public function testUpdateOptionsClampsBoundariesAndFallsBackOnInvalidMode(): void {
		$snapshot = $this->iniSnapshot();
		$this->refreshOptions(['enabled' => 1]);

		try {
			$low = $this->execute('gdc/update-options', [
				'log_max_size_mb' => 0,
				'display_errors_mode' => 'nonsense',
				'log_path' => '../wp-config.php',
			]);
			$high = $this->execute('gdc/update-options', ['log_max_size_mb' => 999]);
		} finally {
			$this->restoreIni($snapshot);
		}

		$this->assertSame(1, $low['options']['log_max_size_mb']);
		$this->assertSame('inherit', $low['options']['display_errors_mode']);
		$this->assertSame('', $low['options']['log_path']);
		$this->assertSame(100, $high['options']['log_max_size_mb']);
	}

	public function testDisablingPluginDoesNotReapplyRuntimeSettings(): void {
		$snapshot = array_merge($this->iniSnapshot(), ['error_reporting' => error_reporting()]);
		error_reporting(E_ALL);
		$this->refreshOptions(['enabled' => 1]);

		try {
			$this->execute('gdc/update-options', [
				'enabled' => false,
				'suppress_warnings' => true,
			]);

			$this->assertSame(E_ALL, error_reporting());
		} finally {
			$this->restoreIni($snapshot);
		}
	}

	public function testUpdateOptionsPatchesOnlySuppliedKeysAndSanitises(): void {
		$snapshot = $this->iniSnapshot();
		$this->refreshOptions(['enabled' => 1]);

		try {
			$result = $this->execute('gdc/update-options', [
				'log_enabled' => false,
				'suppress_warnings' => true,
				'display_errors_mode' => 'off',
				'log_path' => 'logs/custom.log',
				'log_max_size_mb' => 500,
			]);
		} finally {
			$this->restoreIni($snapshot);
		}

		$this->assertSame(
			['log_enabled', 'suppress_warnings', 'display_errors_mode', 'log_path', 'log_max_size_mb'],
			$result['updated']
		);
		$this->assertSame(0, $result['options']['log_enabled']);
		$this->assertSame(1, $result['options']['suppress_warnings']);
		$this->assertSame('off', $result['options']['display_errors_mode']);
		$this->assertSame('logs/custom.log', $result['options']['log_path']);
		$this->assertSame(100, $result['options']['log_max_size_mb']);
		$this->assertSame(1, $result['options']['suppress_notices']);
		$this->assertSame(E_WARNING, $result['runtime']['suppress_mask'] & E_WARNING);
		$this->assertSame('0', $result['runtime']['log_errors']);
	}

	public function testUpdateOptionsRejectsUnknownKeys(): void {
		$result = $this->execute('gdc/update-options', ['unknown_option' => true]);

		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertSame('gdc_empty_patch', $result->get_error_code());
	}

	public function testUpdateOptionsAcceptsDropdownAndPathValues(): void {
		$snapshot = $this->iniSnapshot();
		$this->refreshOptions(['enabled' => 1, 'log_path' => '../wp-config.php']);

		try {
			$result = $this->execute('gdc/update-options', [
				'display_errors_mode' => 'on',
				'log_path' => '../wp-config.php',
			]);
		} finally {
			$this->restoreIni($snapshot);
		}

		$this->assertSame('on', $result['options']['display_errors_mode']);
		$this->assertSame('', $result['options']['log_path']);
	}

	public function testResetOptionsRequiresConfirmAndRestoresDefaults(): void {
		$snapshot = $this->iniSnapshot();
		$this->refreshOptions(['enabled' => 1, 'log_enabled' => 0, 'suppress_warnings' => 1]);

		try {
			$denied = $this->execute('gdc/reset-options', []);
			$result = $this->execute('gdc/reset-options', ['confirm' => true]);
		} finally {
			$this->restoreIni($snapshot);
		}

		$this->assertInstanceOf(\WP_Error::class, $denied);
		$this->assertSame('gdc_confirm_required', $denied->get_error_code());
		$this->assertSame(1, $result['options']['enabled']);
		$this->assertSame(1, $result['options']['log_enabled']);
		$this->assertSame(0, $result['options']['suppress_warnings']);
		$this->assertSame('inherit', $result['options']['display_errors_mode']);
	}

	public function testGetLogReturnsTailWithSeverityLevels(): void {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "line-one\nPHP Warning: two\nPHP Fatal error: three\nPHP Notice: four\ncron five\n");
		$this->refreshOptions(['log_path' => $path]);

		$result = $this->execute('gdc/get-log', ['lines' => 3]);

		$this->assertSame($path, $result['path']);
		$this->assertTrue($result['exists']);
		$this->assertSame(3, count($result['lines']));
		$this->assertSame('PHP Fatal error: three', $result['lines'][0]['text']);
		$this->assertSame('gdc-log-fatal', $result['lines'][0]['level']);
		$this->assertSame('gdc-log-notice', $result['lines'][1]['level']);
		$this->assertSame('gdc-log-cron', $result['lines'][2]['level']);
		$this->assertTrue($result['truncated']);
		$this->assertArrayHasKey('debug', $result);
		$this->assertTrue($result['debug']['wp_debug']);
	}

	public function testGetLogFiltersByContains(): void {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "alpha\nfatal beta\ngamma\n");
		$this->refreshOptions(['log_path' => $path]);

		$result = $this->execute('gdc/get-log', ['lines' => 10, 'contains' => 'fatal']);

		$this->assertCount(1, $result['lines']);
		$this->assertSame('fatal beta', $result['lines'][0]['text']);
	}

	public function testGetLogHandlesMissingFile(): void {
		$this->refreshOptions(['log_path' => $this->runtimePath('wp-content/missing.log')]);

		$result = $this->execute('gdc/get-log');

		$this->assertFalse($result['exists']);
		$this->assertSame([], $result['lines']);
	}

	public function testGetLogClampsLineLimit(): void {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "one\ntwo\nthree\n");
		$this->refreshOptions(['log_path' => $path]);

		$low = $this->execute('gdc/get-log', ['lines' => 0]);
		$high = $this->execute('gdc/get-log', ['lines' => 5000]);

		$this->assertCount(1, $low['lines']);
		$this->assertSame('three', $low['lines'][0]['text']);
		$this->assertCount(3, $high['lines']);
	}

	public function testClearLogHandlesMissingFile(): void {
		$this->refreshOptions(['log_path' => $this->runtimePath('wp-content/missing.log')]);

		$result = $this->execute('gdc/clear-log', ['confirm' => true]);

		$this->assertTrue($result['cleared']);
		$this->assertSame(0, $result['bytes']);
	}

	public function testClearLogReportsFailureForDirectoryPath(): void {
		mkdir($this->runtimePath('wp-content/blocked.log'));
		$this->refreshOptions(['log_path' => 'blocked.log']);

		$result = $this->execute('gdc/clear-log', ['confirm' => true]);

		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertSame('gdc_log_clear_failed', $result->get_error_code());
	}

	public function testGetLogHandlesDirectoryPath(): void {
		mkdir($this->runtimePath('wp-content/blocked.log'));
		$this->refreshOptions(['log_path' => 'blocked.log']);

		$result = $this->execute('gdc/get-log');

		$this->assertSame([], $result['lines']);
	}

	public function testUpdateWpConfigRejectsEmptyConstants(): void {
		$result = $this->execute('gdc/update-wp-config', [
			'confirm' => true,
			'constants' => [],
		]);

		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertSame('gdc_empty_patch', $result->get_error_code());
	}

	public function testUpdateWpConfigReportsWriteFailure(): void {
		$config = rtrim(ABSPATH, '/\\') . '/wp-config.php';
		$parent = dirname(rtrim(ABSPATH, '/\\')) . '/wp-config.php';
		$saved = [];

		foreach ([$config, $parent] as $file) {
			if (file_exists($file) && ! is_dir($file)) {
				$saved[$file] = (string) file_get_contents($file);
				unlink($file);
			}
		}

		mkdir($config);

		try {
			$result = $this->execute('gdc/update-wp-config', [
				'confirm' => true,
				'constants' => ['WP_DEBUG' => true],
			]);
		} finally {
			rmdir($config);
			foreach ($saved as $file => $content) {
				file_put_contents($file, $content);
			}
		}

		$this->assertInstanceOf(\WP_Error::class, $result);
		$this->assertSame('gdc_wp_config_write_failed', $result->get_error_code());
	}

	public function testAddFillsDefaultSchemaAndPermissionCallback(): void {
		$method = new \ReflectionMethod(\GDC_Abilities::class, 'add');
		if (PHP_VERSION_ID < 80100) {
			$method->setAccessible(true);
		}
		$method->invoke(null, 'gdc/test-defaults', ['label' => 'Test']);

		$ability = $this->ability('gdc/test-defaults');

		$this->assertSame('object', $ability['input_schema']['type']);
		$this->assertArrayHasKey('default', $ability['input_schema']);
		$this->assertSame([], $ability['input_schema']['default']);
		$this->assertSame('gdc-debug', $ability['category']);
		$this->assertTrue(($ability['permission_callback'])());
	}

	public function testWpConfigAbilitiesReportMissingConfig(): void {
		$config = rtrim(ABSPATH, '/\\') . '/wp-config.php';
		$parent = dirname(rtrim(ABSPATH, '/\\')) . '/wp-config.php';
		$saved = [];

		foreach ([$config, $parent] as $file) {
			if (file_exists($file)) {
				$saved[$file] = (string) file_get_contents($file);
				unlink($file);
			}
		}

		try {
			$read = $this->execute('gdc/get-wp-config');
			$write = $this->execute('gdc/update-wp-config', [
				'confirm' => true,
				'constants' => ['WP_DEBUG' => true],
			]);
		} finally {
			foreach ($saved as $file => $content) {
				file_put_contents($file, $content);
			}
		}

		$this->assertInstanceOf(\WP_Error::class, $read);
		$this->assertSame('gdc_wp_config_missing', $read->get_error_code());
		$this->assertInstanceOf(\WP_Error::class, $write);
		$this->assertSame('gdc_wp_config_not_writable', $write->get_error_code());
	}

	public function testClearLogRequiresConfirmAndTruncatesFile(): void {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "something\n");
		$this->refreshOptions(['log_path' => $path]);

		$denied = $this->execute('gdc/clear-log', []);
		$this->assertInstanceOf(\WP_Error::class, $denied);

		$result = $this->execute('gdc/clear-log', ['confirm' => true]);

		$this->assertTrue($result['cleared']);
		$this->assertSame(10, $result['bytes']);
		$this->assertSame('', (string) file_get_contents($path));
	}

	public function testWpConfigAbilitiesReadAndWriteConstants(): void {
		if (! is_dir(ABSPATH)) {
			mkdir(ABSPATH, 0777, true);
		}

		$config = rtrim(ABSPATH, '/\\') . '/wp-config.php';
		file_put_contents(
			$config,
			"<?php\ndefine( 'WP_DEBUG', true );\n/* That's all, stop editing! Happy publishing. */\n"
		);

		$read = $this->execute('gdc/get-wp-config');
		$this->assertSame(str_replace('\\', '/', $config), str_replace('\\', '/', $read['path']));
		$this->assertTrue($read['constants']['WP_DEBUG']['value']);
		$this->assertFalse($read['constants']['SAVEQUERIES']['defined']);

		$denied = $this->execute('gdc/update-wp-config', [
			'constants' => ['WP_DEBUG' => false],
		]);
		$this->assertInstanceOf(\WP_Error::class, $denied);

		$result = $this->execute('gdc/update-wp-config', [
			'confirm' => true,
			'constants' => [
				'WP_DEBUG' => false,
				'WP_DEBUG_LOG' => 'logs/debug.log',
				'SCRIPT_DEBUG' => true,
				'UNKNOWN' => true,
			],
		]);

		$this->assertSame(['WP_DEBUG', 'WP_DEBUG_LOG', 'SCRIPT_DEBUG'], array_keys($result['updated']));
		$this->assertSame(['UNKNOWN'], $result['ignored']);
		$this->assertFalse($result['constants']['WP_DEBUG']['value']);
		$this->assertSame("'logs/debug.log'", $result['constants']['WP_DEBUG_LOG']['raw']);
		$this->assertTrue($result['constants']['SCRIPT_DEBUG']['value']);
		$this->assertNotSame('', $result['backup']);
		$this->assertFileExists($result['backup']);
	}

	public function testGetOptionsReturnsOptionsAndRuntimeState(): void {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "one\ntwo\n");
		$this->refreshOptions(['enabled' => 1, 'suppress_warnings' => 1, 'log_path' => $path]);

		$result = $this->execute('gdc/get-options');

		$this->assertSame(1, $result['options']['suppress_warnings']);
		$this->assertArrayHasKey('error_reporting', $result['runtime']);
		$this->assertArrayHasKey('display_errors', $result['runtime']);
		$this->assertSame($path, $result['runtime']['log_path']);
		$this->assertTrue($result['runtime']['log_exists']);
		$this->assertSame(8, $result['runtime']['log_size']);
		$this->assertArrayHasKey('mu_dropin_installed', $result['runtime']);
		$this->assertArrayHasKey('api_context', $result['runtime']);
		$this->assertSame(E_WARNING, $result['runtime']['suppress_mask'] & E_WARNING);
	}

	public function testGetTransientsAbilityReturnsSummaryAndDiagnostics(): void {
		$GLOBALS['gdc_test_state']['wpdb_results'] = [
			['option_name' => '_transient_foo', 'value_size' => '100', 'timeout' => (string) (time() + 3600)],
			['option_name' => '_transient_old', 'value_size' => '50', 'timeout' => '1000'],
		];

		$result = $this->execute('gdc/get-transients');

		$this->assertSame(2, $result['summary']['total']);
		$this->assertSame(1, $result['summary']['expired']);
		$this->assertSame(2, $result['total']);
		$this->assertFalse($result['truncated']);
		$this->assertCount(2, $result['transients']);
		$this->assertArrayHasKey('external_cache', $result['diagnostics']);
	}

	public function testGetTransientsAbilityFiltersExpiredRows(): void {
		$GLOBALS['gdc_test_state']['wpdb_results'] = [
			['option_name' => '_transient_foo', 'value_size' => '100', 'timeout' => (string) (time() + 3600)],
			['option_name' => '_transient_old', 'value_size' => '50', 'timeout' => '1000'],
		];

		$result = $this->execute('gdc/get-transients', ['only_expired' => true]);

		$this->assertSame(1, $result['total']);
		$this->assertSame(2, $result['summary']['total'], 'summary describes the full table, not the filtered slice');
		$this->assertSame(1, $result['summary']['expired']);
		$this->assertSame('old', $result['transients'][0]['key']);
	}

	public function testPurgeExpiredTransientsAbilityRequiresConfirm(): void {
		$denied = $this->execute('gdc/purge-expired-transients', []);
		$this->assertInstanceOf(\WP_Error::class, $denied);
		$this->assertSame('gdc_confirm_required', $denied->get_error_code());

		$result = $this->execute('gdc/purge-expired-transients', ['confirm' => true]);
		$this->assertTrue($result['purged']);
		$this->assertArrayHasKey('rows_deleted', $result);
		$this->assertSame(0, $result['rows_deleted']);
	}

	public function testGetConstantsAbilityIncludesPluginConstantsAndMasksSecrets(): void {
		if (! defined('GDC_ABILITY_TEST_SECRET')) {
			define('GDC_ABILITY_TEST_SECRET', 'super-secret-value');
		}

		$result = $this->execute('gdc/get-constants');
		$this->assertArrayHasKey('debug', $result['groups']);
		$this->assertArrayHasKey('plugin-theme', $result['groups']);
		$this->assertSame('*** (masked)', $result['groups']['plugin-theme']['GDC_ABILITY_TEST_SECRET']);

		$filtered = $this->execute('gdc/get-constants', ['group' => 'debug', 'search' => 'DEBUG']);
		$this->assertSame(['debug'], array_keys($filtered['groups']));
		$this->assertNotEmpty($filtered['groups']['debug']);
		foreach (array_keys($filtered['groups']['debug']) as $name) {
			$this->assertStringContainsString('DEBUG', $name);
		}
	}

	public function testEnableDebugLoggingAbilityRequiresConfirmAndWritesConstants(): void {
		if (! is_dir(ABSPATH)) {
			mkdir(ABSPATH, 0777, true);
		}

		$config = rtrim(ABSPATH, '/\\') . '/wp-config.php';
		file_put_contents($config, "<?php\ndefine( 'WP_DEBUG', false );\n");

		$denied = $this->execute('gdc/enable-debug-logging', []);
		$this->assertInstanceOf(\WP_Error::class, $denied);
		$this->assertSame('gdc_confirm_required', $denied->get_error_code());

		$result = $this->execute('gdc/enable-debug-logging', ['confirm' => true]);

		$this->assertIsArray($result);
		$this->assertArrayHasKey('WP_DEBUG', $result['updated']);
		$this->assertArrayHasKey('WP_DEBUG_LOG', $result['updated']);
		$this->assertNotSame('', $result['backup']);
		$this->assertFileExists($result['backup']);

		$content = (string) file_get_contents($config);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
		$this->assertStringContainsString("define( 'WP_DEBUG_LOG', true );", $content);
	}

	public function testGetCronEventsAbilityReturnsEventsAndSummary(): void {
		$GLOBALS['gdc_test_state']['cron_array'] = [
			time() + 600 => [
				'ability_cron_hook' => [
					'hash' => [ 'schedule' => '', 'interval' => 0, 'args' => [] ],
				],
			],
		];

		$result = $this->execute('gdc/get-cron-events');

		$this->assertArrayHasKey('events', $result);
		$this->assertSame('ability_cron_hook', $result['events'][0]['hook']);
		$this->assertArrayHasKey('summary', $result);
	}

	public function testGetHttpLogAbilityReturnsCapturingFlagAndRequests(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = [
			[ 'ts' => time(), 'method' => 'GET', 'url' => 'https://x.test', 'status' => 200, 'error' => '' ],
		];

		$result = $this->execute('gdc/get-http-log');

		$this->assertFalse($result['capturing']);
		$this->assertCount(1, $result['requests']);
	}

	public function testGetAutoloadedOptionsAbilityReturnsShownStats(): void {
		$GLOBALS['gdc_test_state']['wpdb_results'] = [
			[ 'option_name' => 'big_option', 'value_size' => '2048' ],
		];

		$result = $this->execute('gdc/get-autoloaded-options');

		$this->assertSame('big_option', $result['options'][0]['name']);
		$this->assertSame(1, $result['stats']['count']);
		$this->assertSame(2048, $result['stats']['total_size']);
	}

	public function testUpdateWpConfigPreservesExistingLogPathWhenEnabling(): void {
		if (! is_dir(ABSPATH)) {
			mkdir(ABSPATH, 0777, true);
		}

		$config = rtrim(ABSPATH, '/\\') . '/wp-config.php';
		file_put_contents($config, "<?php\ndefine( 'WP_DEBUG_LOG', '/custom/path/debug.log' );\n");

		$result = $this->execute('gdc/update-wp-config', [
			'confirm'   => true,
			'constants' => [ 'WP_DEBUG_LOG' => true ],
		]);

		$this->assertIsArray($result);
		$content = (string) file_get_contents($config);
		$this->assertStringContainsString("define( 'WP_DEBUG_LOG', '/custom/path/debug.log' );", $content);
	}

	public function testGetSchemaListsEveryRegisteredAbility(): void {
		$schema    = $this->execute('gdc/get-schema');
		$registered = array_keys($this->state('abilities'));

		$this->assertSame($registered, $schema['abilities']);
	}

	public function testUpdateWpConfigTreatsStringFalseAsFalse(): void {
		if (! is_dir(ABSPATH)) {
			mkdir(ABSPATH, 0777, true);
		}

		$config = rtrim(ABSPATH, '/\\') . '/wp-config.php';
		file_put_contents($config, "<?php\ndefine( 'WP_DEBUG', true );\n");

		$result = $this->execute('gdc/update-wp-config', [
			'confirm'   => true,
			'constants' => [ 'WP_DEBUG' => 'false' ],
		]);

		$this->assertIsArray($result);
		$this->assertFalse($result['constants']['WP_DEBUG']['value']);
	}

	public function testToBoolNormalisesNumbersAndFallbacks(): void {
		$method = new \ReflectionMethod(\GDC_Abilities::class, 'to_bool');

		$this->assertTrue($method->invoke(null, 1.5));
		$this->assertFalse($method->invoke(null, 0.0));
		$this->assertFalse($method->invoke(null, null));
		$this->assertTrue($method->invoke(null, array('x')));
	}

	public function testReadTailDropsPartialFirstLineForLargeFiles(): void {
		$path = $this->runtimePath('wp-content/abilities-tail.log');
		$line = str_repeat('x', 200) . "\n";
		file_put_contents($path, str_repeat($line, 100) . "last line\n");

		$method = new \ReflectionMethod(\GDC_Abilities::class, 'read_tail');
		$result = $method->invoke(null, $path, 2);

		$this->assertContains('last line', $result[0]);
		$this->assertTrue($result[1], 'Older lines must be reported as dropped.');
	}
}

<?php
declare(strict_types=1);

namespace GDC\Tests;

final class WpConfigDebugTest extends WordPressTestCase {
	private string $config_dir;
	private string $config_path;

	protected function setUp(): void {
		parent::setUp();
		$this->config_dir  = $this->runtimePath('wordpress');
		$this->config_path = $this->config_dir . '/wp-config.php';

		if (! is_dir($this->config_dir)) {
			mkdir($this->config_dir, 0777, true);
		}
	}

	protected function tearDown(): void {
		if (file_exists($this->config_path)) {
			unlink($this->config_path);
		}
		foreach (glob($this->config_path . '.gdc-backup-*') ?: [] as $backup) {
			@unlink($backup);
		}
		foreach (glob(WP_CONTENT_DIR . '/gdc-backups/wp-config.php.gdc-backup-*') ?: [] as $backup) {
			@unlink($backup);
		}

		parent::tearDown();
	}

	private function writeConfig(string $content): void {
		file_put_contents($this->config_path, $content);
	}

	/**
	 * @return string[]
	 */
	private function backupFiles(): array {
		$files = glob(\GDC_WpConfig_Debug::backup_dir() . '/wp-config.php.gdc-backup-*') ?: [];
		$files = array_merge($files, glob($this->config_path . '.gdc-backup-*') ?: []);

		return $files;
	}

	public function testFindWpConfigReturnsPathWhenExists(): void {
		$this->writeConfig("<?php\n// config\n");

		$found = \GDC_WpConfig_Debug::find_wp_config();

		$this->assertSame(
			str_replace('\\', '/', $this->config_path),
			str_replace('\\', '/', $found)
		);
	}

	public function testFindWpConfigReturnsEmptyStringWhenMissing(): void {
		if (file_exists($this->config_path)) {
			unlink($this->config_path);
		}

		$found = \GDC_WpConfig_Debug::find_wp_config();

		$this->assertSame('', $found);
	}

	public function testBackupWpConfigCreatesUniqueTimestampedCopies(): void {
		$this->assertSame('', \GDC_WpConfig_Debug::backup_wp_config($this->config_path));

		$this->writeConfig("<?php\n// config\n");

		$first = \GDC_WpConfig_Debug::backup_wp_config($this->config_path);

		$this->assertNotSame('', $first);
		$this->assertFileExists($first);
		$this->assertSame("<?php\n// config\n", (string) file_get_contents($first));

		$this->writeConfig("<?php\n// updated\n");

		$second = \GDC_WpConfig_Debug::backup_wp_config($this->config_path);

		$this->assertNotSame($first, $second, 'two saves inside one second must not share a backup');
		$this->assertSame("<?php\n// updated\n", (string) file_get_contents($second));
	}

	public function testReadConstantsDetectsDefinedTrueConstant(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\n");

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertTrue($constants['WP_DEBUG']['defined']);
		$this->assertTrue($constants['WP_DEBUG']['value']);
	}

	public function testReadConstantsDetectsDefinedFalseConstant(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', false );\n");

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertTrue($constants['WP_DEBUG']['defined']);
		$this->assertFalse($constants['WP_DEBUG']['value']);
	}

	public function testReadConstantsReturnsNotDefinedForMissingConstant(): void {
		$this->writeConfig("<?php\n// no WP_DEBUG here\n");

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertFalse($constants['WP_DEBUG']['defined']);
	}

	public function testReadConstantsDetectsAllSupportedConstants(): void {
		$this->writeConfig(
			"<?php\n" .
			"define( 'WP_DEBUG', true );\n" .
			"define( 'WP_DEBUG_LOG', true );\n" .
			"define( 'WP_DEBUG_DISPLAY', false );\n" .
			"define( 'SCRIPT_DEBUG', true );\n" .
			"define( 'SAVEQUERIES', false );\n"
		);

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertTrue($constants['WP_DEBUG']['defined']);
		$this->assertTrue($constants['WP_DEBUG_LOG']['defined']);
		$this->assertTrue($constants['WP_DEBUG_DISPLAY']['defined']);
		$this->assertTrue($constants['SCRIPT_DEBUG']['defined']);
		$this->assertTrue($constants['SAVEQUERIES']['defined']);
	}

	public function testSetConstantUpdatesExistingConstant(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', false );\n");

		$result = \GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true');

		$this->assertTrue($result);
		$content = file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
		$this->assertStringNotContainsString("define( 'WP_DEBUG', false );", $content);
	}

	public function testSetConstantInsertsBeforeStopEditingMarker(): void {
		$this->writeConfig(
			"<?php\n" .
			"/* That's all, stop editing! Happy publishing. */\n"
		);

		$result = \GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true');

		$this->assertTrue($result);
		$content = file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
	}

	public function testSetConstantReturnsFalseForUnknownConstant(): void {
		$this->writeConfig("<?php\n");

		$result = \GDC_WpConfig_Debug::set_constant($this->config_path, 'UNKNOWN_CONSTANT', 'true');

		$this->assertFalse($result);
	}

	public function testSetConstantReturnsFalseWhenFileNotExists(): void {
		$result = \GDC_WpConfig_Debug::set_constant('/nonexistent/wp-config.php', 'WP_DEBUG', 'true');

		$this->assertFalse($result);
	}

	public function testSetConstantReplacesMultilineDefine(): void {
		$this->writeConfig("<?php\ndefine(\n\t'WP_DEBUG',\n\tfalse\n);\n");

		$this->assertTrue(\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true'));

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
		$this->assertStringNotContainsString("\tfalse", $content);
	}

	public function testSetConstantKeepsMultilineDefinesForOtherConstants(): void {
		$this->writeConfig("<?php\ndefine(\n\t'OTHER_CONST',\n\ttrue\n);\n");

		$this->assertTrue(\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true'));

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("'OTHER_CONST'", $content);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
	}

	public function testSetConstantKeepsUnterminatedDefineAndAppendsNewOne(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG',\n");

		$this->assertTrue(\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true'));

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG',\n", $content);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
	}

	public function testSetConstantInsertsBeforeAbsolutePathMarker(): void {
		$this->writeConfig("<?php\n/** Absolute path to the WordPress directory. */\n");

		$this->assertTrue(\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true'));

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
	}

	public function testReadConstantsReturnsEmptyForMissingFile(): void {
		$this->assertSame([], \GDC_WpConfig_Debug::read_constants($this->config_path . '.missing'));
	}

	public function testStripPhpCommentsHandlesEscapedQuotes(): void {
		$method = new \ReflectionMethod(\GDC_WpConfig_Debug::class, 'strip_php_comments');

		$code   = '"a\\"b" // comment';
		$result = (string) $method->invoke(null, $code);

		$this->assertStringNotContainsString('// comment', $result);
		$this->assertStringContainsString('a\\"b', $result);
	}

	public function testParseRawValueReturnsTrueForTrueString(): void {
		$this->assertTrue(\GDC_WpConfig_Debug::parse_raw_value('true'));
		$this->assertTrue(\GDC_WpConfig_Debug::parse_raw_value('1'));
		$this->assertTrue(\GDC_WpConfig_Debug::parse_raw_value('TRUE'));
	}

	public function testParseRawValueReturnsFalseForFalseString(): void {
		$this->assertFalse(\GDC_WpConfig_Debug::parse_raw_value('false'));
		$this->assertFalse(\GDC_WpConfig_Debug::parse_raw_value('0'));
		$this->assertFalse(\GDC_WpConfig_Debug::parse_raw_value(''));
	}

	public function testGetWpDebugStatusReturnsNullWhenNoConfig(): void {
		if (file_exists($this->config_path)) {
			unlink($this->config_path);
		}

		$status = \GDC_WpConfig_Debug::get_wp_debug_status();

		$this->assertNull($status);
	}

	public function testGetWpDebugStatusReturnsTrueWhenEnabled(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\n");

		$status = \GDC_WpConfig_Debug::get_wp_debug_status();

		$this->assertTrue($status);
	}

	public function testGetWpDebugStatusReturnsFalseWhenDisabled(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', false );\n");

		$status = \GDC_WpConfig_Debug::get_wp_debug_status();

		$this->assertFalse($status);
	}

	public function testRenderOutputsFormWithSwitches(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\n");

		ob_start();
		\GDC_WpConfig_Debug::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('WP_DEBUG', $html);
		$this->assertStringContainsString('gdc_wpcfg[WP_DEBUG]', $html);
	}

	public function testRenderShowsConstantStateAsOnOrOff(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\ndefine( 'SCRIPT_DEBUG', false );\n");

		ob_start();
		\GDC_WpConfig_Debug::render();
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/Currently\s*<strong class="gdc-tx-green">ON<\/strong>/', $html );
		$this->assertMatchesRegularExpression( '/Currently\s*<strong class="gdc-dim">OFF<\/strong>/', $html );
	}

	public function testRenderShowsWarningWhenConfigNotFound(): void {		if (file_exists($this->config_path)) {
			unlink($this->config_path);
		}

		ob_start();
		\GDC_WpConfig_Debug::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('not found', $html);
	}

	public function testSetConstantAppendsWhenNoMarkers(): void {
		$this->writeConfig("<?php\n// minimal config\n");

		\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true');

		$content = file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
	}

	public function testSetConstantIgnoresLineCommentedDefine(): void {
		$this->writeConfig("<?php\n// define( 'WP_DEBUG', false );\n");

		\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true');

		$content = file_get_contents($this->config_path);
		$this->assertStringContainsString("// define( 'WP_DEBUG', false );", $content);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
	}

	public function testSetConstantIgnoresBlockCommentedDefine(): void {
		$this->writeConfig("<?php\n/*\ndefine( 'WP_DEBUG', false );\n*/\n");

		\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true');

		$content = file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG', false );", $content);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
		$lineCount = substr_count($content, "define( 'WP_DEBUG', true );");
		$this->assertSame(1, $lineCount);
	}

	public function testReadConstantsIgnoresBlockCommentedDefine(): void {
		$this->writeConfig("<?php\n/*\ndefine( 'WP_DEBUG', true );\n*/\n");

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertFalse($constants['WP_DEBUG']['defined']);
	}

	public function testReadConstantsIgnoresLineCommentedDefine(): void {
		$this->writeConfig("<?php\n// define( 'WP_DEBUG', true );\n");

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertFalse($constants['WP_DEBUG']['defined']);
	}

	public function testHandleActionSetsConstantToFalse(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\n");

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';
		$_POST['gdc_wpcfg']     = [];

		try {
			\GDC_WpConfig_Debug::handle_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('gdc_cfg_saved=1', $e->location);
		}

		$content = file_get_contents($this->config_path);
		$this->assertStringContainsString('false', $content);
	}

	public function testHandleActionRedirectsOnNoWriteConfig(): void {
		if (file_exists($this->config_path)) {
			unlink($this->config_path);
		}

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';

		try {
			\GDC_WpConfig_Debug::handle_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('gdc_cfg_error=nowrite', $e->location);
		}
	}

	public function testHandleActionCreatesBackupBeforeWriting(): void {
		$original = "<?php\n// my config\ndefine( 'WP_DEBUG', true );\n";
		$this->writeConfig($original);

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';
		$_POST['gdc_wpcfg']     = [];

		try {
			\GDC_WpConfig_Debug::handle_action();
		} catch (\GDC_Test_RedirectException $e) {
		}

		$backups = $this->backupFiles();
		$this->assertNotEmpty($backups, 'a backup copy must be created before wp-config.php is modified');
		$this->assertStringContainsString('gdc-backups', $backups[0], 'backups must not be written to the web root');
		$latest = end($backups);
		$this->assertSame($original, file_get_contents($latest));

		// The live file must still have been updated.
		$this->assertStringContainsString('false', (string) file_get_contents($this->config_path));
	}

	public function testRenderOutputsWpDebugLogPathInput(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG_LOG', true );\n");

		ob_start();
		\GDC_WpConfig_Debug::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc_wpcfg[WP_DEBUG_LOG_value]', $html);
		$this->assertStringContainsString('type="text"', $html);
	}

	public function testHandleActionWritesStringPathForWpDebugLog(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\n");

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';
		$_POST['gdc_wpcfg']     = [
			'WP_DEBUG_LOG'         => '1',
			'WP_DEBUG_LOG_value'   => 'custom/debug.log',
		];

		try {
			\GDC_WpConfig_Debug::handle_action();
		} catch (\GDC_Test_RedirectException $e) {
		}

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG_LOG', 'custom/debug.log' )", $content);
	}

	public function testHandleActionIgnoresEmptyWpDebugLogPathValue(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\n");

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';
		$_POST['gdc_wpcfg']     = [
			'WP_DEBUG_LOG'       => '1',
			'WP_DEBUG_LOG_value' => '',
		];

		try {
			\GDC_WpConfig_Debug::handle_action();
		} catch (\GDC_Test_RedirectException $e) {
		}

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG_LOG', true )", $content);
	}

	public function testHandleActionSkipsWhenNoPOSTKey(): void {
		$_POST = [];

		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', false );\n");

		\GDC_WpConfig_Debug::handle_action();

		$content = file_get_contents($this->config_path);
		$this->assertStringContainsString('false', $content);
	}

	public function testIsWpDebugHelpersReflectRuntimeConstants(): void {
		$this->assertTrue(\GDC_WpConfig_Debug::is_wp_debug_on());
		$this->assertFalse(\GDC_WpConfig_Debug::is_wp_debug_log_on());
		$this->assertFalse(\GDC_WpConfig_Debug::get_wp_debug_log_value());
	}

	public function testHandleQuickEnableActionSkipsWithoutPOSTFlag(): void {
		$this->writeConfig("<?php\n");

		\GDC_WpConfig_Debug::handle_quick_enable_action();

		$this->assertStringNotContainsString( 'WP_DEBUG_LOG', (string) file_get_contents( $this->config_path ) );
	}

	public function testHandleQuickEnableActionWritesDebugConstantsAndRedirects(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', false );\n");

		$_POST['gdc_quick_debug'] = '1';
		$_POST['gdc_return_tab']  = 'log';
		$_POST['_wpnonce']        = 'test_nonce';

		try {
			\GDC_WpConfig_Debug::handle_quick_enable_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('page=globus-debug-control', $e->location);
			$this->assertStringContainsString('tab=log', $e->location);
			$this->assertStringContainsString('gdc_debug_enabled=1', $e->location);
		}

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);
		$this->assertStringContainsString("define( 'WP_DEBUG_LOG', true );", $content);
		$this->assertNotEmpty($this->backupFiles());
	}

	public function testHandleQuickEnableRedirectsToWpcfgWhenNotWritable(): void {
		if (file_exists($this->config_path)) {
			unlink($this->config_path);
		}

		$_POST['gdc_quick_debug'] = '1';
		$_POST['_wpnonce']        = 'test_nonce';

		try {
			\GDC_WpConfig_Debug::handle_quick_enable_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('page=globus-debug-control', $e->location);
			$this->assertStringContainsString('tab=wpcfg', $e->location);
			$this->assertStringContainsString('gdc_cfg_error=nowrite', $e->location);
		}
	}

	public function testRenderDependencyNoticeOffersQuickFixWhenLogDisabled(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\n");

		ob_start();
		\GDC_WpConfig_Debug::render_dependency_notice( 'log' );
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-debug-dependency', $html);
		$this->assertStringContainsString('gdc_quick_debug', $html);
		$this->assertStringContainsString('gdc_return_tab', $html);
	}

	public function testRenderQuickEnableFormUsesOverviewReturnTab(): void {
		ob_start();
		\GDC_WpConfig_Debug::render_quick_enable_form( 'overview' );
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-quick-debug-form', $html);
		$this->assertStringContainsString('name="gdc_quick_debug"', $html);
		$this->assertStringContainsString('name="gdc_return_tab" value="overview"', $html);
		$this->assertStringContainsString('Enable WP_DEBUG_LOG', $html);
	}

	public function testRenderQuickEnableFormUsesCustomLabel(): void {
		ob_start();
		\GDC_WpConfig_Debug::render_quick_enable_form( 'overview', 'Turn it on' );
		$html = ob_get_clean();

		$this->assertStringContainsString('Turn it on', $html);
		$this->assertStringNotContainsString('Enable WP_DEBUG', $html);
	}

	public function testRenderQuickEnableFormOffersDebugAndLogWhenDebugIsOff(): void {
		$GLOBALS['gdc_test_state']['filter_overrides']['gdc_wp_debug_on'] = false;

		ob_start();
		\GDC_WpConfig_Debug::render_quick_enable_form( 'overview' );
		$html = ob_get_clean();

		$this->assertStringContainsString('Enable WP_DEBUG + WP_DEBUG_LOG', $html);
	}

	public function testHandleQuickEnableActionAllowsOverviewReturnTab(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', false );\n");

		$_POST['gdc_quick_debug'] = '1';
		$_POST['gdc_return_tab']  = 'overview';
		$_POST['_wpnonce']        = 'test_nonce';

		try {
			\GDC_WpConfig_Debug::handle_quick_enable_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('page=globus-debug-control', $e->location);
			$this->assertStringContainsString('gdc_debug_enabled=1', $e->location);
			$this->assertStringNotContainsString('tab=wpcfg', $e->location);
		}
	}

	public function testParseRawValueReturnsUnquotedString(): void {
		$this->assertSame('/custom/path/debug.log', \GDC_WpConfig_Debug::parse_raw_value("'/custom/path/debug.log'"));
		$this->assertSame('C:/logs/debug.log', \GDC_WpConfig_Debug::parse_raw_value('"C:/logs/debug.log"'));
		$this->assertTrue(\GDC_WpConfig_Debug::parse_raw_value('true'));
		$this->assertFalse(\GDC_WpConfig_Debug::parse_raw_value('false'));
	}

	public function testReadConstantsReturnsStringValueForLogPath(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG_LOG', '/custom/path/debug.log' );\n");

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertSame('/custom/path/debug.log', $constants['WP_DEBUG_LOG']['value']);
	}

	public function testHandleActionPreservesExistingCustomLogPathWhenFieldEmpty(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\ndefine( 'WP_DEBUG_LOG', '/custom/path/debug.log' );\n");

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';
		$_POST['gdc_wpcfg']      = [ 'WP_DEBUG_LOG' => '1', 'WP_DEBUG_LOG_value' => '' ];

		try {
			\GDC_WpConfig_Debug::handle_action();
		} catch (\GDC_Test_RedirectException $e) {
		}

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG_LOG', '/custom/path/debug.log' )", $content);
	}

	public function testRenderPrefillsCustomLogPath(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG_LOG', '/custom/path/debug.log' );\n");

		ob_start();
		\GDC_WpConfig_Debug::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('value="/custom/path/debug.log"', $html);
	}

	public function testHandleActionDoesNotBackupWhenNothingChanges(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\n");

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';
		$_POST['gdc_wpcfg']      = [ 'WP_DEBUG' => '1' ];

		try {
			\GDC_WpConfig_Debug::handle_action();
		} catch (\GDC_Test_RedirectException $e) {
		}

		$this->assertSame([], $this->backupFiles());
	}

	public function testPruneBackupsKeepsNewestFive(): void {
		$this->writeConfig("<?php\n");

		for ($i = 0; $i < 7; $i++) {
			file_put_contents($this->config_path . '.gdc-backup-2026010' . $i . '-000000', 'x');
		}

		\GDC_WpConfig_Debug::prune_backups($this->config_path, 5);

		$this->assertCount(5, glob(\GDC_WpConfig_Debug::backup_dir() . '/wp-config.php.gdc-backup-*') ?: []);
		$this->assertSame([], glob($this->config_path . '.gdc-backup-*') ?: [], 'legacy backups must leave the web root');
	}

	public function testBackupDirectoryIsProtected(): void {
		$this->writeConfig("<?php\n// config\n");

		$backup = \GDC_WpConfig_Debug::backup_wp_config($this->config_path);

		$this->assertNotSame('', $backup);
		$this->assertStringStartsWith(\GDC_WpConfig_Debug::backup_dir() . '/', $backup);
		$this->assertStringContainsString('Require all denied', (string) file_get_contents(\GDC_WpConfig_Debug::backup_dir() . '/.htaccess'));
		$this->assertFileExists(\GDC_WpConfig_Debug::backup_dir() . '/index.php');
	}

	public function testSetConstantRewritesMultilineDefine(): void {
		$this->writeConfig("<?php\ndefine(\n\t'WP_DEBUG',\n\tfalse\n);\n");

		$this->assertTrue(\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true'));

		$content = (string) file_get_contents($this->config_path);

		$this->assertSame(1, substr_count($content, 'define('), 'the old multiline define must be replaced, not duplicated');
		$this->assertStringContainsString("define( 'WP_DEBUG', true );", $content);

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertTrue($constants['WP_DEBUG']['value']);
	}

	public function testSetConstantRewritesMultilineDefineInsideConditional(): void {
		$this->writeConfig("<?php\nif ( true ) {\n\tdefine(\n\t\t'WP_DEBUG',\n\t\tfalse\n\t);\n}\n");

		$this->assertTrue(\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'true'));

		$content = (string) file_get_contents($this->config_path);

		$this->assertStringContainsString("if ( true ) {\n\tdefine( 'WP_DEBUG', true );", $content);
		$this->assertSame(1, substr_count($content, 'define('));
	}

	public function testRestoreBackupRestoresOriginalContent(): void {
		$this->writeConfig("<?php\n// original\n");
		$backup = \GDC_WpConfig_Debug::backup_wp_config($this->config_path);
		$this->writeConfig("<?php\n// changed\n");

		$method = new \ReflectionMethod(\GDC_WpConfig_Debug::class, 'restore_backup');
		$method->invoke(null, $this->config_path, $backup);

		$this->assertSame("<?php\n// original\n", (string) file_get_contents($this->config_path));
	}

	public function testHandleActionRequiresCapability(): void {
		$original = "<?php\ndefine( 'WP_DEBUG', true );\n";
		$this->writeConfig($original);

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';
		$_POST['gdc_wpcfg']      = [];
		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		\GDC_WpConfig_Debug::handle_action();

		$this->assertSame($original, (string) file_get_contents($this->config_path));
	}

	public function testHandleActionStopsOnInvalidNonce(): void {
		$original = "<?php\ndefine( 'WP_DEBUG', true );\n";
		$this->writeConfig($original);

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['gdc_wpcfg']      = [];
		$GLOBALS['gdc_test_state']['referer_fails'] = true;

		try {
			\GDC_WpConfig_Debug::handle_action();
			$this->fail('Expected a nonce failure.');
		} catch (\GDC_Test_WpDieException $e) {
			$this->assertSame($original, (string) file_get_contents($this->config_path));
		}
	}

	public function testHandleActionEnablesMissingConstantFromRealCheckboxValue(): void {
		$this->writeConfig("<?php\n// no debug constants\n");

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';
		$_POST['gdc_wpcfg']      = [ 'WP_DEBUG' => '1' ];

		try {
			\GDC_WpConfig_Debug::handle_action();
		} catch (\GDC_Test_RedirectException $e) {
		}

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);
		$this->assertTrue($constants['WP_DEBUG']['defined']);
		$this->assertTrue($constants['WP_DEBUG']['value']);
	}

	public function testHandleActionKeepsTrueConstantWhenChecked(): void {
		$this->writeConfig("<?php\ndefine( 'WP_DEBUG', true );\n");

		$_POST['gdc_wpcfg_save'] = '1';
		$_POST['_wpnonce']       = 'test_nonce';
		$_POST['gdc_wpcfg']      = [ 'WP_DEBUG' => '1' ];

		try {
			\GDC_WpConfig_Debug::handle_action();
		} catch (\GDC_Test_RedirectException $e) {
		}

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);
		$this->assertTrue($constants['WP_DEBUG']['value']);
	}

	public function testIsFieldCheckedAcceptsFormAndApiValues(): void {
		foreach ([ '1', 1, 'true', true, 'on', 'yes' ] as $value) {
			$this->assertTrue(\GDC_WpConfig_Debug::is_field_checked($value));
		}

		foreach ([ '', '0', 0, 'false', false, 'off', null, [] ] as $value) {
			$this->assertFalse(\GDC_WpConfig_Debug::is_field_checked($value));
		}
	}

	public function testReadConstantsDetectsInlineDefine(): void {
		$this->writeConfig("<?php\nif ( ! defined( 'WP_DEBUG' ) ) { define( 'WP_DEBUG', true ); }\n");

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertTrue($constants['WP_DEBUG']['defined']);
		$this->assertTrue($constants['WP_DEBUG']['value']);
	}

	public function testSetConstantUpdatesInlineDefine(): void {
		$this->writeConfig("<?php\nif ( ! defined( 'WP_DEBUG' ) ) { define( 'WP_DEBUG', true ); }\n");

		$this->assertTrue(\GDC_WpConfig_Debug::set_constant($this->config_path, 'WP_DEBUG', 'false'));

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'WP_DEBUG', false );", $content);
		$this->assertStringNotContainsString("define( 'WP_DEBUG', true );", $content);
		$this->assertSame(1, substr_count($content, "define( 'WP_DEBUG'"));
	}

	public function testReadConstantsIgnoresCommentedAndStringContent(): void {
		$this->writeConfig(
			"<?php\n" .
			"// define( 'WP_DEBUG', true );\n" .
			"# define( 'WP_DEBUG', true );\n" .
			"/* define( 'WP_DEBUG', true ); */\n" .
			"\$url = 'https://example.test/#anchor';\n"
		);

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertFalse($constants['WP_DEBUG']['defined']);
	}

	// -------------------------------------------------------------------------
	// Security constants
	// -------------------------------------------------------------------------

	public function testReadConstantsDetectsSecurityToggles(): void {
		$this->writeConfig(
			"<?php\n" .
			"define( 'WP_DISABLE_FATAL_ERROR_HANDLER', true );\n" .
			"define( 'DISALLOW_FILE_EDIT', true );\n" .
			"define( 'DISALLOW_FILE_MODS', false );\n"
		);

		$constants = \GDC_WpConfig_Debug::read_constants($this->config_path);

		$this->assertTrue($constants['WP_DISABLE_FATAL_ERROR_HANDLER']['defined']);
		$this->assertTrue($constants['WP_DISABLE_FATAL_ERROR_HANDLER']['value']);
		$this->assertTrue($constants['DISALLOW_FILE_EDIT']['value']);
		$this->assertFalse($constants['DISALLOW_FILE_MODS']['value']);
		$this->assertNotSame('', $constants['DISALLOW_FILE_MODS']['hint']);
	}

	public function testSetConstantWritesSecurityToggle(): void {
		$this->writeConfig("<?php\n// no debug constants\n");

		$this->assertTrue(\GDC_WpConfig_Debug::set_constant($this->config_path, 'DISALLOW_FILE_EDIT', 'true'));

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'DISALLOW_FILE_EDIT', true );", $content);
	}

	public function testSetConstantPreservesExistingSecurityToggle(): void {
		$this->writeConfig("<?php\ndefine( 'DISALLOW_FILE_MODS', false );\n");

		$this->assertTrue(\GDC_WpConfig_Debug::set_constant($this->config_path, 'DISALLOW_FILE_MODS', 'true'));

		$content = (string) file_get_contents($this->config_path);
		$this->assertStringContainsString("define( 'DISALLOW_FILE_MODS', true );", $content);
		$this->assertStringNotContainsString("define( 'DISALLOW_FILE_MODS', false );", $content);
		$this->assertSame(1, substr_count($content, "define( 'DISALLOW_FILE_MODS'"));
	}

	public function testRenderListsSecurityTogglesWithHints(): void {
		$this->writeConfig("<?php\n// no debug constants\n");

		ob_start();
		\GDC_WpConfig_Debug::render();
		$html = (string) ob_get_clean();

		foreach (['wp_disable_fatal_error_handler', 'disallow_file_edit', 'disallow_file_mods'] as $slug) {
			$this->assertStringContainsString('gdc-wpcfg-' . $slug, $html);
		}

		$this->assertStringContainsString('Stops core from showing the recovery-mode screen', $html);
		$this->assertStringContainsString('Removes the plugin and theme file editor', $html);
		$this->assertStringContainsString('Blocks plugin and theme installs', $html);
	}

	// -------------------------------------------------------------------------
	// Backups list and restore
	// -------------------------------------------------------------------------

	private function createBackup(string $suffix, string $content, ?int $mtime = null): string {
		$dir = \GDC_WpConfig_Debug::backup_dir();

		if (! is_dir($dir)) {
			mkdir($dir, 0777, true);
		}

		$path = $dir . '/wp-config.php.gdc-backup-' . $suffix;
		file_put_contents($path, $content);

		if (null !== $mtime) {
			touch($path, $mtime);
		}

		return $path;
	}

	public function testGetBackupsReturnsNewestFirst(): void {
		$this->writeConfig("<?php\n// current\n");

		$old = $this->createBackup('20260101-000000-000000', 'old', 1767225600);
		$new = $this->createBackup('20260102-000000-000000', 'new', 1767312000);

		$backups = \GDC_WpConfig_Debug::get_backups($this->config_path);

		$this->assertCount(2, $backups);
		$this->assertSame(basename($new), $backups[0]['name']);
		$this->assertSame(basename($old), $backups[1]['name']);
		$this->assertSame(3, $backups[0]['size']);
	}

	public function testHandleRestoreActionRestoresSelectedBackup(): void {
		$this->writeConfig("<?php\n// current\n");
		$backup = $this->createBackup('20260102-000000-000000', "<?php\n// restored\n");

		$_POST['gdc_restore_backup'] = '1';
		$_POST['gdc_backup_path']    = addslashes($backup);
		$_POST['_wpnonce']           = 'test_nonce';

		try {
			\GDC_WpConfig_Debug::handle_restore_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('gdc_cfg_restored=1', $e->location);
		}

		$this->assertSame("<?php\n// restored\n", (string) file_get_contents($this->config_path));
	}

	public function testHandleRestoreActionRejectsArbitraryFile(): void {
		$this->writeConfig("<?php\n// current\n");

		$evil = $this->runtimePath('wp-content/evil.php');
		file_put_contents($evil, "<?php\n// evil\n");

		$_POST['gdc_restore_backup'] = '1';
		$_POST['gdc_backup_path']    = addslashes($evil);
		$_POST['_wpnonce']           = 'test_nonce';

		try {
			\GDC_WpConfig_Debug::handle_restore_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('gdc_cfg_error=restore', $e->location);
		}

		$this->assertSame("<?php\n// current\n", (string) file_get_contents($this->config_path));
	}

	public function testHandleRestoreActionRequiresCapability(): void {
		$this->writeConfig("<?php\n// current\n");
		$backup = $this->createBackup('20260102-000000-000000', "<?php\n// restored\n");

		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		$_POST['gdc_restore_backup'] = '1';
		$_POST['gdc_backup_path']    = addslashes($backup);
		$_POST['_wpnonce']           = 'test_nonce';

		\GDC_WpConfig_Debug::handle_restore_action();

		$this->assertSame("<?php\n// current\n", (string) file_get_contents($this->config_path));
	}

	public function testHandleRestoreActionRejectsInvalidNonce(): void {
		$this->writeConfig("<?php\n// current\n");
		$backup = $this->createBackup('20260102-000000-000000', "<?php\n// restored\n");

		$GLOBALS['gdc_test_state']['referer_fails'] = true;

		$_POST['gdc_restore_backup'] = '1';
		$_POST['gdc_backup_path']    = addslashes($backup);
		$_POST['_wpnonce']           = 'test_nonce';

		try {
			\GDC_WpConfig_Debug::handle_restore_action();
			$this->fail('Expected a nonce failure.');
		} catch (\GDC_Test_WpDieException $e) {
			$this->assertSame("<?php\n// current\n", (string) file_get_contents($this->config_path));
		}
	}

	public function testRenderShowsBackupListWithRestoreButtons(): void {
		$this->writeConfig("<?php\n// current\n");
		$backup = $this->createBackup('20260102-000000-000000', "<?php\n// restored\n");

		ob_start();
		\GDC_WpConfig_Debug::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString('id="gdc-wpconfig-backups"', $html);
		$this->assertStringContainsString(basename($backup), $html);
		$this->assertStringContainsString('name="gdc_backup_path"', $html);
		$this->assertStringContainsString('>Restore<', str_replace(["\n", "\t", ' '], '', $html));
	}

	public function testRenderShowsEmptyBackupState(): void {
		$this->writeConfig("<?php\n// current\n");

		foreach (glob(\GDC_WpConfig_Debug::backup_dir() . '/wp-config.php.gdc-backup-*') ?: [] as $file) {
			unlink($file);
		}

		ob_start();
		\GDC_WpConfig_Debug::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString('No wp-config.php backups yet.', $html);
	}
}

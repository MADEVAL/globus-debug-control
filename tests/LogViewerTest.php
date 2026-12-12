<?php
declare(strict_types=1);

namespace GDC\Tests;

final class LogViewerTest extends WordPressTestCase {
	public function testGetLogPathReturnsDefaultWhenNoneConfigured(): void {
		$this->refreshOptions([
			'enabled'    => 1,
			'log_enabled' => 1,
			'log_path'   => '',
		]);

		$path = \GDC_Log_Viewer::get_log_path();

		$this->assertStringEndsWith('/debug.log', $path);
	}

	public function testGetLogPathUsesConfiguredRelativePath(): void {
		$this->refreshOptions([
			'enabled'    => 1,
			'log_enabled' => 1,
			'log_path'   => 'logs/custom.log',
		]);

		$path = \GDC_Log_Viewer::get_log_path();

		$this->assertStringContainsString('logs/custom.log', $path);
	}

	public function testClassifyLineParseErrorReturnsCorrectClass(): void {
		$this->assertSame('gdc-log-fatal', \GDC_Log_Viewer::classify_line('[12-Apr-2026 10:00:00 UTC] PHP Parse error: syntax error'));
	}

	public function testClassifyLineWarningReturnsCorrectClass(): void {
		$this->assertSame('gdc-log-warning', \GDC_Log_Viewer::classify_line('[12-Apr-2026 10:00:00 UTC] PHP Warning: Division by zero'));
	}

	public function testClassifyLineNoticeReturnsCorrectClass(): void {
		$this->assertSame('gdc-log-notice', \GDC_Log_Viewer::classify_line('[12-Apr-2026 10:00:00 UTC] PHP Notice: Undefined variable'));
	}

	public function testClassifyLineDeprecatedReturnsNoticeClass(): void {
		$this->assertSame('gdc-log-notice', \GDC_Log_Viewer::classify_line('[12-Apr-2026 10:00:00 UTC] PHP Deprecated: Use of mysql_ functions is deprecated'));
	}

	public function testClassifyLineCronReturnsCorrectClass(): void {
		$this->assertSame('gdc-log-cron', \GDC_Log_Viewer::classify_line('wp-cron: running scheduled event'));
	}

	public function testClassifyLineUnknownReturnsInfoClass(): void {
		$this->assertSame('gdc-log-info', \GDC_Log_Viewer::classify_line('Some generic log message'));
	}

	public function testClassifyLineDoesNotMatchCronInsideAnotherWord(): void {
		$this->assertSame('gdc-log-info', \GDC_Log_Viewer::classify_line('Synchronize completed in 120 ms'));
	}

	public function testHandleClearActionSkipsWhenNoPOSTKey(): void {
		$_POST = [];

		$log_path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($log_path, "line1\nline2\n");

		\GDC_Log_Viewer::handle_clear_action();

		$this->assertSame("line1\nline2\n", file_get_contents($log_path));
	}

	public function testHandleClearActionClearsFile(): void {
		$log_path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($log_path, "line1\nline2\n");

		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$_POST['gdc_clear_log'] = '1';
		$_POST['_wpnonce']      = 'test_nonce';

		try {
			\GDC_Log_Viewer::handle_clear_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('cleared=1', $e->location);
		}

		$this->assertSame('', file_get_contents($log_path));
	}

	public function testRenderOutputsEmptyStateWhenNoLogFile(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-log-viewer', $html);
	}

	public function testRenderOutputsLogLinesWhenFileExists(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "[12-Apr-2026] PHP Warning: test warning\n[12-Apr-2026] PHP Notice: test notice\n");

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('test warning', $html);
		$this->assertStringContainsString('test notice', $html);
	}

	public function testHandleDownloadActionSkipsWhenGdcDlNotSet(): void {
		$_GET = [];

		\GDC_Log_Viewer::handle_download_action();

		$this->assertTrue(true);
	}

	public function testHandleDownloadActionDiesWhenFileNotExists(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		$_GET['gdc_dl']   = '1';
		$_GET['_wpnonce'] = 'test_nonce';

		$this->expectException(\GDC_Test_WpDieException::class);
		\GDC_Log_Viewer::handle_download_action();
	}

	public function testRenderOutputsCodeMirrorTextareaWhenFileExists(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "[12-Apr-2026] PHP Warning: test warning\n[12-Apr-2026] PHP Notice: test notice\n");

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-log-viewer', $html);
		$this->assertStringContainsString('gdc-log-code', $html);
		$this->assertStringContainsString('gdc-log-line-data', $html);
	}

	public function testRenderAlwaysOutputsToolbarWithGenerateButton(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-log-workbench', $html);
		$this->assertStringContainsString('gdc-filterbar', $html);
		$this->assertStringContainsString('gdc-log-tools', $html);
		$this->assertStringContainsString('gdc-generate-error', $html);
		$this->assertStringContainsString('gdc-live-toggle', $html);
		$this->assertStringContainsString('gdc-error-type', $html);
		$this->assertStringNotContainsString('gdc-log-toolbar', $html);
	}

	public function testRenderEmbedsConfiguredRefreshInterval(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026] PHP Warning: test\n",
			[],
			['log_refresh_interval' => 3]
		);

		$this->assertMatchesRegularExpression('/"refreshInterval"\s*:\s*3/', $html);
	}

	public function testRenderDisablesLiveTailWhenRefreshIsOff(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026] PHP Warning: test\n",
			[],
			['log_refresh_interval' => 0]
		);

		$this->assertMatchesRegularExpression('/id="gdc-live-toggle"[\s\S]{0,240}?disabled=/', $html);
		$this->assertMatchesRegularExpression('/"refreshInterval"\s*:\s*0/', $html);
	}

	public function testRenderKeepsLiveTailEnabledByDefault(): void {
		$html = $this->write_log_and_render("[12-Apr-2026] PHP Warning: test\n");

		$this->assertMatchesRegularExpression('/"refreshInterval"\s*:\s*5/', $html);
		$this->assertDoesNotMatchRegularExpression('/id="gdc-live-toggle"[\s\S]{0,240}?disabled=/', $html);
	}

	public function testRenderToolbarPresentWhenLogEmpty(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, '');

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-log-workbench', $html);
		$this->assertStringContainsString('gdc-generate-error', $html);
		$this->assertStringContainsString('gdc-log-empty-state', $html);
	}

	public function testAjaxLogStatusReturnsMtimeAndSize(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "test line\n");

		try {
			\GDC_Log_Viewer::ajax_log_status();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
		$this->assertArrayHasKey('mtime', $response['data']);
		$this->assertArrayHasKey('size', $response['data']);
		$this->assertGreaterThan(0, $response['data']['size']);
	}

	public function testAjaxLogStatusReturnsZerosWhenNoFile(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		try {
			\GDC_Log_Viewer::ajax_log_status();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
		$this->assertSame(0, $response['data']['mtime']);
		$this->assertSame(0, $response['data']['size']);
	}

	public function testAjaxLogStatusForbiddenWhenNoCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		try {
			\GDC_Log_Viewer::ajax_log_status();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertFalse($response['success']);
	}

	public function testAjaxGenerateErrorNoticeTriggersError(): void {
		$this->refreshOptions([
			'enabled'          => 1,
			'log_enabled'      => 1,
			'log_path'         => '',
			'suppress_notices' => 0,
		]);

		$_POST['type']        = 'notice';
		$_POST['_ajax_nonce'] = 'test_nonce';

		$triggered = false;
		set_error_handler(function () use (&$triggered) {
			$triggered = true;
			return true;
		});

		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		} finally {
			restore_error_handler();
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
		$this->assertSame('notice', $response['data']['type']);
		$this->assertTrue($triggered);
	}

	public function testAjaxGenerateErrorWarningSucceeds(): void {
		$this->refreshOptions(['enabled' => 1]);
		$_POST['type']        = 'warning';
		$_POST['_ajax_nonce'] = 'test_nonce';

		set_error_handler(function () { return true; });
		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		} finally {
			restore_error_handler();
		}

		$this->assertTrue($GLOBALS['gdc_test_state']['json_response']['success']);
		$this->assertSame('warning', $GLOBALS['gdc_test_state']['json_response']['data']['type']);
	}

	public function testAjaxGenerateErrorDeprecatedSucceeds(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'suppress_deprecated' => 0,
		]);
		$_POST['type']        = 'deprecated';
		$_POST['_ajax_nonce'] = 'test_nonce';

		set_error_handler(function () { return true; });
		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		} finally {
			restore_error_handler();
		}

		$this->assertTrue($GLOBALS['gdc_test_state']['json_response']['success']);
	}

	public function testAjaxGenerateErrorRejectsInvalidType(): void {
		$this->refreshOptions(['enabled' => 1]);
		$_POST['type']        = 'invalid_type';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertFalse($response['success']);
	}

	public function testAjaxGenerateErrorForbiddenWhenNoCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can'] = false;
		$_POST['type']        = 'notice';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertFalse($response['success']);
	}

	public function testAjaxGenerateErrorTypeErrorSucceeds(): void {
		$this->refreshOptions(['enabled' => 1]);
		$_POST['type']        = 'error';
		$_POST['_ajax_nonce'] = 'test_nonce';

		set_error_handler(function () { return true; });
		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		} finally {
			restore_error_handler();
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
		$this->assertSame('error', $response['data']['type']);
	}

	public function testAjaxGenerateErrorDoesNotUseFatalEUserError(): void {
		$this->refreshOptions(['enabled' => 1]);
		$_POST['type']        = 'error';
		$_POST['_ajax_nonce'] = 'test_nonce';

		// No permissive handler: a real E_USER_ERROR would terminate the test
		// process before this assertion.
		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
	}

	public function testAjaxGenerateErrorRejectsSuppressedType(): void {
		$this->refreshOptions([
			'enabled'          => 1,
			'suppress_notices' => 1,
		]);
		$_POST['type']        = 'notice';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertFalse($response['success']);
		$this->assertSame(409, $GLOBALS['gdc_test_state']['json_status']);
	}

	public function testHandleClearActionReportsFailureWhenTruncationFails(): void {
		mkdir($this->runtimePath('wp-content/blocked.log'));
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => 'blocked.log',
		]);

		$_POST['gdc_clear_log'] = '1';
		$_POST['_wpnonce']      = 'test_nonce';

		try {
			\GDC_Log_Viewer::handle_clear_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('gdc_clear_error=1', $e->location);
			$this->assertStringNotContainsString('cleared=1', $e->location);
			return;
		}

		$this->fail('Expected a redirect.');
	}

	public function testHandleClearActionStopsOnInvalidNonce(): void {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "line\n");
		$this->refreshOptions(['log_path' => 'debug.log']);

		$_POST['gdc_clear_log'] = '1';
		$GLOBALS['gdc_test_state']['referer_fails'] = true;

		try {
			\GDC_Log_Viewer::handle_clear_action();
			$this->fail('Expected a nonce failure.');
		} catch (\GDC_Test_WpDieException $e) {
			$this->assertSame("line\n", (string) file_get_contents($path));
		}
	}

	public function testHandleClearActionRequiresCapability(): void {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "line\n");
		$this->refreshOptions(['log_path' => 'debug.log']);

		$_POST['gdc_clear_log'] = '1';
		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		\GDC_Log_Viewer::handle_clear_action();

		$this->assertSame("line\n", (string) file_get_contents($path));
	}

	public function testHandleClearFatalActionDeletesLastFatalAndHistory(): void {
		$record = ['ts' => 1, 'message' => 'boom', 'file' => 'a.php', 'line' => 1];
		$GLOBALS['gdc_test_state']['options']['gdc_last_fatal']    = $record;
		$GLOBALS['gdc_test_state']['options']['gdc_fatal_history'] = [$record];

		$_POST['gdc_clear_fatal'] = '1';
		$_POST['_wpnonce']        = 'test_nonce';

		try {
			\GDC_Log_Viewer::handle_clear_fatal_action();
			$this->fail('Expected a redirect.');
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('cleared=1', $e->location);
		}

		$this->assertContains('gdc_last_fatal', $this->state('deleted_options'));
		$this->assertContains('gdc_fatal_history', $this->state('deleted_options'));
	}

	public function testHandleClearFatalActionRequiresCapability(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_last_fatal'] = ['ts' => 1, 'message' => 'boom'];

		$_POST['gdc_clear_fatal'] = '1';
		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		\GDC_Log_Viewer::handle_clear_fatal_action();

		$this->assertNotContains('gdc_last_fatal', $this->state('deleted_options') ?? []);
	}

	public function testHandleDownloadActionRequiresCapability(): void {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "line\n");
		$this->refreshOptions(['log_path' => 'debug.log']);

		$_GET['gdc_dl'] = '1';
		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		$this->expectException(\GDC_Test_WpDieException::class);
		\GDC_Log_Viewer::handle_download_action();
	}

	public function testAjaxGenerateErrorExceptionSucceeds(): void {
		$this->refreshOptions(['enabled' => 1]);
		$_POST['type']        = 'exception';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
		$this->assertSame('exception', $response['data']['type']);
	}

	public function testAjaxGenerateErrorFatalSucceeds(): void {
		$this->refreshOptions(['enabled' => 1]);
		$_POST['type']        = 'fatal';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
		$this->assertSame('fatal', $response['data']['type']);
	}

	public function testAjaxGenerateErrorParseSucceeds(): void {
		$this->refreshOptions(['enabled' => 1]);
		$_POST['type']        = 'parse';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
		$this->assertSame('parse', $response['data']['type']);
	}

	public function testRenderOutputsWrapCheckboxWhenLogNotEmpty(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "[12-Apr-2026] PHP Warning: test wrap toggle\n");

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-log-wrap-toggle', $html);
		$this->assertStringContainsString('gdc-log-wrap-label', $html);
	}

	public function testRenderDoesNotOutputWrapCheckboxWhenLogEmpty(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, '');

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringNotContainsString('gdc-log-wrap-toggle', $html);
	}

	public function testRenderShowsTailNoticeForLargeLogFile(): void {
		$path = \GDC_Log_Viewer::get_log_path();
		$dir  = dirname($path);
		if (! is_dir($dir)) {
			mkdir($dir, 0777, true);
		}

		// File larger than the 2 MB render budget.
		$handle = fopen($path, 'w');
		fseek($handle, 2 * 1024 * 1024 + 1024);
		fwrite($handle, "\n");
		fclose($handle);

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-log-tail-notice', $html);
		$this->assertStringContainsString('last', strtolower($html));
	}

	public function testRenderHasNoTailNoticeForSmallLogFile(): void {
		$path = \GDC_Log_Viewer::get_log_path();
		$dir  = dirname($path);
		if (! is_dir($dir)) {
			mkdir($dir, 0777, true);
		}
		file_put_contents($path, "line one\nline two\n");

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringNotContainsString('gdc-log-tail-notice', $html);
	}

	public function testRenderShowsLastFatalBannerWhenStored(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_last_fatal'] = [
			'ts'      => time(),
			'message' => 'Call to undefined function broken()',
			'file'    => '/srv/www/x.php',
			'line'    => 12,
		];

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-last-fatal', $html);
		$this->assertStringContainsString('Call to undefined function broken()', $html);
	}

	public function testRenderHasNoFatalBannerWhenNothingStored(): void {
		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringNotContainsString('gdc-last-fatal', $html);
	}

	public function testRenderSelectContainsAllSevenErrorTypes(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		foreach (['notice', 'warning', 'deprecated', 'error', 'exception', 'fatal', 'parse'] as $type) {
			$this->assertStringContainsString('value="' . $type . '"', $html, "Missing option for type: $type");
		}
	}

	// -------------------------------------------------------------------------
	// get_suppressed_types()
	// -------------------------------------------------------------------------

	public function testGetSuppressedTypesDefaultsToNoticesAndDeprecated(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'suppress_notices'    => 1,
			'suppress_warnings'   => 0,
			'suppress_deprecated' => 1,
		]);

		$types = \GDC_Log_Viewer::get_suppressed_types();

		$this->assertContains('notice', $types);
		$this->assertContains('deprecated', $types);
		$this->assertNotContains('warning', $types);
	}

	public function testGetSuppressedTypesIncludesWarningWhenEnabled(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'suppress_notices'    => 0,
			'suppress_warnings'   => 1,
			'suppress_deprecated' => 0,
		]);

		$types = \GDC_Log_Viewer::get_suppressed_types();

		$this->assertSame(['warning'], $types);
	}

	public function testGetSuppressedTypesReturnsEmptyWhenNothingSuppressed(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'suppress_notices'    => 0,
			'suppress_warnings'   => 0,
			'suppress_deprecated' => 0,
		]);

		$this->assertSame([], \GDC_Log_Viewer::get_suppressed_types());
	}

	public function testGetSuppressedTypesAllThreeSuppressed(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'suppress_notices'    => 1,
			'suppress_warnings'   => 1,
			'suppress_deprecated' => 1,
		]);

		$types = \GDC_Log_Viewer::get_suppressed_types();

		$this->assertContains('notice', $types);
		$this->assertContains('warning', $types);
		$this->assertContains('deprecated', $types);
		$this->assertCount(3, $types);
	}

	public function testGetSuppressedTypesNeverIncludesNonTriggerTypes(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'suppress_notices'    => 1,
			'suppress_warnings'   => 1,
			'suppress_deprecated' => 1,
		]);

		$types = \GDC_Log_Viewer::get_suppressed_types();

		foreach (['error', 'exception', 'fatal', 'parse'] as $type) {
			$this->assertNotContains($type, $types, "Type '$type' must never appear in suppressed list");
		}
	}

	public function testRenderEmbedsSuppressedTypesInScript(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'log_enabled'         => 1,
			'log_path'            => '',
			'suppress_notices'    => 1,
			'suppress_warnings'   => 0,
			'suppress_deprecated' => 1,
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('"suppressedTypes"', $html);
		$this->assertMatchesRegularExpression('/"suppressedTypes"\s*:\s*\[/', $html);
	}

	public function testRenderOptionLabelContainsSuppressedWhenTypeSuppressed(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'log_enabled'         => 1,
			'log_path'            => '',
			'suppress_notices'    => 1,
			'suppress_warnings'   => 0,
			'suppress_deprecated' => 0,
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		// Notice option should mention suppressed.
		$this->assertMatchesRegularExpression('/value="notice"[^>]*>[^<]*suppressed/i', $html);
		// Warning option should NOT mention suppressed.
		$this->assertDoesNotMatchRegularExpression('/value="warning"[^>]*>[^<]*suppressed/i', $html);
	}

	public function testRenderOptionLabelNotSuppressedWhenDisabled(): void {
		$this->refreshOptions([
			'enabled'             => 1,
			'log_enabled'         => 1,
			'log_path'            => '',
			'suppress_notices'    => 0,
			'suppress_warnings'   => 0,
			'suppress_deprecated' => 0,
		]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		// No option label should mention "suppressed".
		$this->assertDoesNotMatchRegularExpression('/value="\w+"[^>]*>[^<]*suppressed/i', $html);
		$this->assertStringNotContainsString('gdc-suppress-warn', $html);
	}

	public function testGetDebugStateReportsActiveLogging(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
		]);

		$state = \GDC_Log_Viewer::get_debug_state();

		$this->assertTrue($state['wp_debug']);
		$this->assertTrue($state['plugin_enabled']);
		$this->assertTrue($state['log_enabled']);
		$this->assertTrue($state['logging_active']);
	}

	public function testGetDebugStateReportsInactiveLoggingWhenPluginDisabled(): void {
		$this->refreshOptions([
			'enabled'     => 0,
			'log_enabled' => 1,
		]);

		$state = \GDC_Log_Viewer::get_debug_state();

		$this->assertFalse($state['plugin_enabled']);
		$this->assertFalse($state['logging_active']);
	}

	public function testRenderShowsDependencyNoticeWhenWpDebugLogOff(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
		]);

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-debug-dependency', $html);
		$this->assertStringContainsString('WP_DEBUG_LOG is off', $html);
	}

	public function testAjaxGenerateErrorRejectsWhenLoggingInactive(): void {
		$this->refreshOptions([
			'enabled'     => 0,
			'log_enabled' => 1,
		]);
		$_POST['type']        = 'notice';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$this->assertFalse($GLOBALS['gdc_test_state']['json_response']['success']);
	}

	public function testGetDebugStateCountsCoreLoggingWhenPluginDisabled(): void {
		$this->refreshOptions([
			'enabled'     => 0,
			'log_enabled' => 0,
		]);
		$GLOBALS['gdc_test_state']['filter_overrides']['gdc_wp_debug_log_on'] = true;

		$state = \GDC_Log_Viewer::get_debug_state();

		$this->assertFalse($state['plugin_enabled']);
		$this->assertTrue($state['logging_active'], 'core writes debug.log when WP_DEBUG_LOG is on');
	}

	public function testGetDebugStateInactiveWhenNothingWritesTheLog(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 0,
		]);

		$this->assertFalse(\GDC_Log_Viewer::get_debug_state()['logging_active']);
	}

	// -------------------------------------------------------------------------
	// severity_key()
	// -------------------------------------------------------------------------

	public function testSeverityKeyDetectsFatalAndParseErrors(): void {
		$this->assertSame('fatal', \GDC_Log_Viewer::severity_key('PHP Fatal error: Allowed memory size exhausted'));
		$this->assertSame('fatal', \GDC_Log_Viewer::severity_key('PHP Parse error: syntax error, unexpected token'));
		$this->assertSame('fatal', \GDC_Log_Viewer::severity_key('PHP Compile Error: Cannot redeclare function'));
	}

	public function testSeverityKeyDetectsRecoverableAndUncaughtErrors(): void {
		$this->assertSame('error', \GDC_Log_Viewer::severity_key('PHP Recoverable error: Object of class Foo could not be converted'));
		$this->assertSame('error', \GDC_Log_Viewer::severity_key('Uncaught Error: Call to undefined function broken()'));
		$this->assertSame('error', \GDC_Log_Viewer::severity_key('Uncaught TypeError: Argument must be string'));
	}

	public function testSeverityKeyDetectsRemainingLevels(): void {
		$this->assertSame('warning', \GDC_Log_Viewer::severity_key('PHP Warning: Division by zero'));
		$this->assertSame('notice', \GDC_Log_Viewer::severity_key('PHP Notice: Undefined variable'));
		$this->assertSame('deprecated', \GDC_Log_Viewer::severity_key('PHP Deprecated: Function get_magic_quotes_gpc() is deprecated'));
		$this->assertSame('cron', \GDC_Log_Viewer::severity_key('wp-cron: event fired'));
		$this->assertSame('info', \GDC_Log_Viewer::severity_key('Synchronize completed in 120 ms'));
		$this->assertSame('info', \GDC_Log_Viewer::severity_key('Some generic log message'));
	}

	// -------------------------------------------------------------------------
	// parse_log_timestamp()
	// -------------------------------------------------------------------------

	public function testParseLogTimestampReadsUtcStamp(): void {
		$timestamp = \GDC_Log_Viewer::parse_log_timestamp('[12-Apr-2026 10:00:00 UTC] PHP Warning: test');

		$this->assertSame(gmmktime(10, 0, 0, 4, 12, 2026), $timestamp);
	}

	public function testParseLogTimestampHonoursNamedTimezone(): void {
		$expected = (new \DateTimeImmutable(
			'2026-04-12 10:00:00',
			new \DateTimeZone('Europe/Berlin')
		))->getTimestamp();

		$this->assertSame(
			$expected,
			\GDC_Log_Viewer::parse_log_timestamp('[12-Apr-2026 10:00:00 Europe/Berlin] PHP Notice: x')
		);
	}

	public function testParseLogTimestampReturnsNullWithoutStamp(): void {
		$this->assertNull(\GDC_Log_Viewer::parse_log_timestamp('Stack trace: #0 /var/www/html/wp-content/x.php(12)'));
	}

	// -------------------------------------------------------------------------
	// filter_lines()
	// -------------------------------------------------------------------------

	/**
	 * @return string[]
	 */
	private function sample_log_lines(): array {
		return [
			'[12-Apr-2026 10:00:00 UTC] PHP Warning: Timeout in plugin-a.php',
			'[12-Apr-2026 11:00:00 UTC] PHP Notice: Undefined index in plugin-b.php',
			'[13-Apr-2026 09:00:00 UTC] PHP Fatal error: Call to undefined function in plugin-c.php',
			'no timestamp line',
		];
	}

	public function testFilterLinesByQueryIsCaseInsensitive(): void {
		$result = \GDC_Log_Viewer::filter_lines($this->sample_log_lines(), 'TIMEOUT');

		$this->assertSame([$this->sample_log_lines()[0]], array_values($result));
	}

	public function testFilterLinesBySeverity(): void {
		$result = \GDC_Log_Viewer::filter_lines($this->sample_log_lines(), '', 'fatal');

		$this->assertSame([$this->sample_log_lines()[2]], array_values($result));
	}

	public function testFilterLinesByDateRangeDropsUntimestampedLines(): void {
		$from = gmmktime(0, 0, 0, 4, 12, 2026);
		$to   = gmmktime(23, 59, 59, 4, 12, 2026);

		$result = \GDC_Log_Viewer::filter_lines($this->sample_log_lines(), '', 'all', $from, $to);

		$this->assertCount(2, $result);
		$this->assertContains($this->sample_log_lines()[0], $result);
		$this->assertContains($this->sample_log_lines()[1], $result);
		$this->assertNotContains('no timestamp line', $result);
	}

	public function testFilterLinesFromBoundIsInclusive(): void {
		$from = gmmktime(11, 0, 0, 4, 12, 2026);

		$result = \GDC_Log_Viewer::filter_lines($this->sample_log_lines(), '', 'all', $from, null);

		$this->assertCount(2, $result);
		$this->assertNotContains($this->sample_log_lines()[0], $result);
	}

	public function testFilterLinesCombinesQuerySeverityAndDate(): void {
		$from = gmmktime(0, 0, 0, 4, 12, 2026);
		$to   = gmmktime(23, 59, 59, 4, 12, 2026);

		$result = \GDC_Log_Viewer::filter_lines($this->sample_log_lines(), 'plugin', 'warning', $from, $to);

		$this->assertSame([$this->sample_log_lines()[0]], array_values($result));
	}

	public function testFilterLinesReturnsEverythingWithNoFilters(): void {
		$this->assertSame($this->sample_log_lines(), \GDC_Log_Viewer::filter_lines($this->sample_log_lines()));
	}

	public function testFilterLinesMatchesNothing(): void {
		$this->assertSame([], \GDC_Log_Viewer::filter_lines($this->sample_log_lines(), 'not-present-anywhere'));
	}

	// -------------------------------------------------------------------------
	// normalize_filters()
	// -------------------------------------------------------------------------

	public function testNormalizeFiltersKeepsValidValues(): void {
		$filters = \GDC_Log_Viewer::normalize_filters([
			'q'        => '  Timeout  ',
			'severity' => 'warning',
			'from'     => '2026-04-12',
			'to'       => '2026-04-13',
		]);

		$this->assertSame('Timeout', $filters['q']);
		$this->assertSame('warning', $filters['severity']);
		$this->assertSame(gmmktime(0, 0, 0, 4, 12, 2026), $filters['from']);
		$this->assertSame(gmmktime(23, 59, 59, 4, 13, 2026), $filters['to']);
	}

	public function testNormalizeFiltersRejectsUnknownSeverity(): void {
		$this->assertSame('all', \GDC_Log_Viewer::normalize_filters(['severity' => 'javascript'])['severity']);
	}

	public function testNormalizeFiltersRejectsInvalidDates(): void {
		$filters = \GDC_Log_Viewer::normalize_filters([
			'from' => '2026-02-30',
			'to'   => 'yesterday',
		]);

		$this->assertNull($filters['from']);
		$this->assertNull($filters['to']);
	}

	public function testNormalizeFiltersSwapsReversedRange(): void {
		$filters = \GDC_Log_Viewer::normalize_filters([
			'from' => '2026-04-13',
			'to'   => '2026-04-12',
		]);

		$this->assertLessThan($filters['to'], $filters['from']);
		$this->assertSame('2026-04-12', gmdate('Y-m-d', $filters['from']));
		$this->assertSame('2026-04-13', gmdate('Y-m-d', $filters['to']));
	}

	public function testFiltersActiveDetectsEveryField(): void {
		$this->assertFalse(\GDC_Log_Viewer::filters_active(\GDC_Log_Viewer::normalize_filters([])));
		$this->assertTrue(\GDC_Log_Viewer::filters_active(\GDC_Log_Viewer::normalize_filters(['q' => 'x'])));
		$this->assertTrue(\GDC_Log_Viewer::filters_active(\GDC_Log_Viewer::normalize_filters(['severity' => 'fatal'])));
		$this->assertTrue(\GDC_Log_Viewer::filters_active(\GDC_Log_Viewer::normalize_filters(['from' => '2026-04-12'])));
	}

	// -------------------------------------------------------------------------
	// Render: filter controls and filtered output
	// -------------------------------------------------------------------------

	private function write_log_and_render(string $contents, array $get = [], array $options = []): string {
		$this->refreshOptions(array_merge([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		], $options));

		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, $contents);
		$_GET = $get;

		ob_start();
		\GDC_Log_Viewer::render();
		return (string) ob_get_clean();
	}

	public function testRenderOutputsSearchSeverityAndDateControls(): void {
		$html = $this->write_log_and_render("[12-Apr-2026 10:00:00 UTC] PHP Warning: test\n");

		$this->assertStringContainsString('gdc-log-search', $html);
		$this->assertStringContainsString('gdc-log-severity', $html);
		$this->assertStringContainsString('gdc-log-from', $html);
		$this->assertStringContainsString('gdc-log-to', $html);
		$this->assertStringContainsString('name="logq"', $html);
		$this->assertStringContainsString('name="logsev"', $html);
		$this->assertStringContainsString('gdc-log-filters', $html);
	}

	public function testRenderOutputsOnlyMatchingLines(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026] PHP Warning: unique-needle here\n[12-Apr-2026] PHP Notice: other line\n",
			['logq' => 'unique-needle']
		);

		$this->assertStringContainsString('unique-needle here', $html);
		$this->assertStringNotContainsString('other line', $html);
		$this->assertSame('1', $this->attribute_value($html, 'data-gdc-log-match'));
	}

	public function testRenderFiltersBySeverity(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026] PHP Warning: warning-only\n[12-Apr-2026] PHP Notice: notice-only\n",
			['logsev' => 'warning']
		);

		$this->assertStringContainsString('warning-only', $html);
		$this->assertStringNotContainsString('notice-only', $html);
	}

	public function testRenderFiltersByDateRange(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026 10:00:00 UTC] first-day\n[13-Apr-2026 10:00:00 UTC] second-day\n",
			['logfrom' => '2026-04-13', 'logto' => '2026-04-13']
		);

		$this->assertStringContainsString('second-day', $html);
		$this->assertStringNotContainsString('first-day', $html);
	}

	public function testRenderShowsNoMatchStateAndResetLink(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026] PHP Warning: present line\n",
			['logq' => 'absent-term']
		);

		$this->assertStringContainsString('No log lines match the current filters.', $html);
		$this->assertStringContainsString('Reset filters', $html);
		$this->assertSame('0', $this->attribute_value($html, 'data-gdc-log-match'));
	}

	public function testRenderEmbedsActiveQueryForHighlighting(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026] PHP Warning: highlight-me\n",
			['logq' => 'highlight-me']
		);

		$this->assertMatchesRegularExpression('/"query"\s*:\s*"highlight-me"/', $html);
		$this->assertStringContainsString('"maxHighlights"', $html);
	}

	public function testRenderPaginationPreservesFilters(): void {
		$lines = [];
		for ($i = 1; $i <= 250; $i++) {
			$lines[] = sprintf('[12-Apr-2026 10:00:00 UTC] PHP Warning: sharedterm %03d', $i);
		}

		$html = $this->write_log_and_render(implode("\n", $lines) . "\n", ['logq' => 'sharedterm']);

		$this->assertStringContainsString('logpage=2', $html);
		$this->assertStringContainsString('logq=sharedterm', $html);
		$this->assertStringContainsString('1 / 2', $html);
	}

	// -------------------------------------------------------------------------
	// extract_location()
	// -------------------------------------------------------------------------

	public function testExtractLocationFromOnLineSyntax(): void {
		$location = \GDC_Log_Viewer::extract_location(
			'[30-Nov-2026] PHP Fatal error: Call to undefined function in /var/www/html/wp-content/plugins/demo/a.php on line 42'
		);

		$this->assertSame(
			[
				'text' => '/var/www/html/wp-content/plugins/demo/a.php',
				'file' => '/var/www/html/wp-content/plugins/demo/a.php',
				'line' => 42,
			],
			$location
		);
	}

	public function testExtractLocationFromColonSyntax(): void {
		$location = \GDC_Log_Viewer::extract_location(
			'[30-Nov-2026] PHP Warning: something in /var/www/html/wp-content/plugins/demo/a.php:15'
		);

		$this->assertSame('/var/www/html/wp-content/plugins/demo/a.php', $location['file']);
		$this->assertSame(15, $location['line']);
	}

	public function testExtractLocationWithoutInKeyword(): void {
		$location = \GDC_Log_Viewer::extract_location('Stack trace: /var/www/html/wp-content/a.php:77');

		$this->assertSame('/var/www/html/wp-content/a.php:77', $location['text']);
		$this->assertSame(77, $location['line']);
	}

	public function testExtractLocationFromWindowsPath(): void {
		$location = \GDC_Log_Viewer::extract_location(
			'[30-Nov-2026] PHP Fatal error: boom in D:\\site\\wp-content\\plugins\\demo\\a.php on line 9'
		);

		$this->assertSame('D:\\site\\wp-content\\plugins\\demo\\a.php', $location['file']);
		$this->assertSame(9, $location['line']);
	}

	public function testExtractLocationIgnoresUrlsAndLinesWithoutNumbers(): void {
		$this->assertNull(\GDC_Log_Viewer::extract_location('Request to https://example.test/file.php:10 failed'));
		$this->assertNull(\GDC_Log_Viewer::extract_location('Something in /var/www/html/wp-content/a.php broke'));
	}

	// -------------------------------------------------------------------------
	// is_allowed_context_path()
	// -------------------------------------------------------------------------

	private function context_file(string $suffix, string $contents): string {
		$path = $this->runtimePath($suffix);
		$dir  = dirname($path);

		if (! is_dir($dir)) {
			mkdir($dir, 0777, true);
		}

		file_put_contents($path, $contents);

		return $path;
	}

	public function testContextPathAllowsFilesInsideWpContent(): void {
		$file = $this->context_file('wp-content/plugins/demo/context.php', "<?php\n");

		$this->assertTrue(\GDC_Log_Viewer::is_allowed_context_path($file));
	}

	public function testContextPathAllowsFilesInsideAbspath(): void {
		$file = $this->context_file('wordpress/wp-includes/context.php', "<?php\n");

		$this->assertTrue(\GDC_Log_Viewer::is_allowed_context_path($file));
	}

	public function testContextPathRejectsFilesOutsideWordPress(): void {
		$file = $this->context_file('outside.php', "<?php\n");

		$this->assertFalse(\GDC_Log_Viewer::is_allowed_context_path($file));
	}

	public function testContextPathRejectsTraversalOutsideRoots(): void {
		$this->context_file('outside.php', "<?php\n");
		$path = WP_CONTENT_DIR . '/../outside.php';

		$this->assertFalse(\GDC_Log_Viewer::is_allowed_context_path($path));
	}

	public function testContextPathRejectsNonSourceExtensions(): void {
		$file = $this->context_file('wp-content/plugins/demo/readme.txt', 'text');

		$this->assertFalse(\GDC_Log_Viewer::is_allowed_context_path($file));
	}

	public function testContextPathRejectsMissingFile(): void {
		$this->assertFalse(\GDC_Log_Viewer::is_allowed_context_path($this->runtimePath('wp-content/missing.php')));
	}

	// -------------------------------------------------------------------------
	// read_context()
	// -------------------------------------------------------------------------

	private function context_source_file(int $lines = 30): string {
		$contents = [];

		for ($i = 1; $i <= $lines; $i++) {
			$contents[] = "// line $i";
		}

		return $this->context_file('wp-content/plugins/demo/source.php', implode("\n", $contents) . "\n");
	}

	public function testReadContextReturnsTenLinesAroundTarget(): void {
		$context = \GDC_Log_Viewer::read_context($this->context_source_file(), 15);

		$this->assertFalse(is_wp_error($context));
		$this->assertSame(5, $context['start']);
		$this->assertSame(25, $context['end']);
		$this->assertSame(30, $context['total']);
		$this->assertCount(21, $context['lines']);
		$this->assertSame(15, $context['lines'][10]['n']);
		$this->assertTrue($context['lines'][10]['current']);
		$this->assertSame('// line 15', $context['lines'][10]['text']);
	}

	public function testReadContextClampsAtStartAndEnd(): void {
		$file = $this->context_source_file();

		$first = \GDC_Log_Viewer::read_context($file, 1);
		$this->assertSame(1, $first['start']);
		$this->assertSame(11, $first['end']);
		$this->assertCount(11, $first['lines']);

		$last = \GDC_Log_Viewer::read_context($file, 30);
		$this->assertSame(20, $last['start']);
		$this->assertSame(30, $last['end']);
		$this->assertCount(11, $last['lines']);
	}

	public function testReadContextRejectsLineBeyondFile(): void {
		$context = \GDC_Log_Viewer::read_context($this->context_source_file(), 31);

		$this->assertTrue(is_wp_error($context));
		$this->assertSame('gdc_context_out_of_range', $context->get_error_code());
	}

	public function testReadContextRejectsZeroLine(): void {
		$context = \GDC_Log_Viewer::read_context($this->context_source_file(), 0);

		$this->assertTrue(is_wp_error($context));
		$this->assertSame('gdc_context_invalid_line', $context->get_error_code());
	}

	public function testReadContextRejectsForbiddenFile(): void {
		$context = \GDC_Log_Viewer::read_context($this->context_file('outside.php', "<?php\n"), 1);

		$this->assertTrue(is_wp_error($context));
		$this->assertSame('gdc_context_forbidden', $context->get_error_code());
	}

	public function testReadContextRejectsOversizedFile(): void {
		$file = $this->runtimePath('wp-content/plugins/demo/huge.php');
		mkdir(dirname($file), 0777, true);

		$handle = fopen($file, 'w');
		fseek($handle, 2 * 1024 * 1024 + 10);
		fwrite($handle, "\n");
		fclose($handle);

		$context = \GDC_Log_Viewer::read_context($file, 1);

		$this->assertTrue(is_wp_error($context));
		$this->assertSame('gdc_context_too_large', $context->get_error_code());
	}

	// -------------------------------------------------------------------------
	// ajax_log_context()
	// -------------------------------------------------------------------------

	public function testAjaxLogContextReturnsSourceWindow(): void {
		$file = $this->context_source_file();

		$_POST['file']        = $file;
		$_POST['line']        = '3';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_log_context();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];

		$this->assertTrue($response['success']);
		$this->assertSame($file, $response['data']['file']);
		$this->assertSame(3, $response['data']['line']);
		$this->assertCount(13, $response['data']['lines']);
	}

	public function testAjaxLogContextRejectsForbiddenFile(): void {
		$_POST['file']        = $this->context_file('outside.php', "<?php\n");
		$_POST['line']        = '1';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_log_context();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];

		$this->assertFalse($response['success']);
		$this->assertSame(403, $GLOBALS['gdc_test_state']['json_status']);
	}

	public function testAjaxLogContextRequiresCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		$_POST['file']        = $this->context_source_file();
		$_POST['line']        = '1';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_log_context();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];

		$this->assertFalse($response['success']);
		$this->assertSame(403, $GLOBALS['gdc_test_state']['json_status']);
	}

	public function testAjaxLogContextRejectsMissingFileParameter(): void {
		$_POST['line']        = '1';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_log_context();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];

		$this->assertFalse($response['success']);
		$this->assertSame(400, $GLOBALS['gdc_test_state']['json_status']);
	}

	// -------------------------------------------------------------------------
	// Render: context links
	// -------------------------------------------------------------------------

	public function testRenderEmbedsLocationDataAndContextModal(): void {
		$file = $this->runtimePath('wp-content/plugins/demo/source.php');

		$html = $this->write_log_and_render(
			'[30-Nov-2026 15:32:00 UTC] PHP Fatal error: boom in ' . $file . " on line 12\n"
		);

		$this->assertStringContainsString('gdc-context-modal', $html);
		$this->assertStringContainsString('gdc-context-code', $html);
		$this->assertStringContainsString('"contextNonce"', $html);
		$this->assertStringContainsString('"loc"', $html);
		$this->assertStringContainsString('"line":12', $html);
	}

	public function testRenderIncludesInfoLinesThatCarryALocation(): void {
		$file = $this->runtimePath('wp-content/plugins/demo/source.php');

		$html = $this->write_log_and_render(
			'Plain message mentioning ' . $file . ":8 without severity prefix\n"
		);

		$this->assertStringContainsString('"loc"', $html);
		$this->assertStringContainsString('"line":8', $html);
	}

	// -------------------------------------------------------------------------
	// group_key() / group_lines()
	// -------------------------------------------------------------------------

	public function testGroupKeyIgnoresTimestampAndMemorySuffix(): void {
		$first  = '[12-Apr-2026 10:00:00 UTC] PHP Warning: boom';
		$second = '[13-Apr-2026 23:59:59 Europe/Berlin] PHP Warning: boom [memory: 1024 bytes]';

		$this->assertSame('PHP Warning: boom', \GDC_Log_Viewer::group_key($first));
		$this->assertSame('PHP Warning: boom', \GDC_Log_Viewer::group_key($second));
	}

	public function testGroupKeyKeepsMessageDifferences(): void {
		$this->assertNotSame(
			\GDC_Log_Viewer::group_key('[12-Apr-2026] PHP Warning: one'),
			\GDC_Log_Viewer::group_key('[12-Apr-2026] PHP Warning: two')
		);
	}

	public function testGroupLinesCountsRepeatsAndTracksFirstAndLastSeen(): void {
		$lines = [
			'[12-Apr-2026 12:00:00 UTC] PHP Warning: boom',
			'[12-Apr-2026 11:00:00 UTC] PHP Warning: boom',
			'[12-Apr-2026 10:30:00 UTC] PHP Notice: other',
			'[12-Apr-2026 10:00:00 UTC] PHP Warning: boom',
		];

		$groups = \GDC_Log_Viewer::group_lines($lines);

		$this->assertCount(2, $groups);
		$this->assertSame($lines[0], $groups[0]['line']);
		$this->assertSame(3, $groups[0]['count']);
		$this->assertSame(gmmktime(10, 0, 0, 4, 12, 2026), $groups[0]['first']);
		$this->assertSame(gmmktime(12, 0, 0, 4, 12, 2026), $groups[0]['last']);
		$this->assertSame(1, $groups[1]['count']);
		$this->assertSame($lines[2], $groups[1]['line']);
	}

	public function testGroupLinesHandlesMissingTimestamps(): void {
		$groups = \GDC_Log_Viewer::group_lines(['no stamp warning', 'no stamp warning']);

		$this->assertCount(1, $groups);
		$this->assertSame(2, $groups[0]['count']);
		$this->assertNull($groups[0]['first']);
		$this->assertNull($groups[0]['last']);
	}

	public function testGroupLinesReturnsEmptyArrayForNoLines(): void {
		$this->assertSame([], \GDC_Log_Viewer::group_lines([]));
	}

	// -------------------------------------------------------------------------
	// Render: grouped view
	// -------------------------------------------------------------------------

	public function testRenderGroupsIdenticalLinesAndEmbedsMetadata(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026 12:00:00 UTC] PHP Warning: boom\n"
			. "[12-Apr-2026 11:00:00 UTC] PHP Warning: boom\n"
			. "[12-Apr-2026 10:00:00 UTC] PHP Notice: other\n",
			['loggroup' => '1']
		);

		$this->assertSame('1', $this->attribute_value($html, 'data-gdc-log-grouped'));
		$this->assertSame('2', $this->attribute_value($html, 'data-gdc-log-match'));
		$this->assertSame('3', $this->attribute_value($html, 'data-gdc-log-lines'));
		$this->assertSame(1, substr_count($html, 'PHP Warning: boom'));
		$this->assertStringContainsString('"n":2', $html);
		$this->assertStringContainsString('"first":"2026-04-12 11:00:00"', $html);
		$this->assertStringContainsString('"last":"2026-04-12 12:00:00"', $html);
		$this->assertStringContainsString('gdc-btn--ghost', $html, 'grouping alone must offer a reset link');
	}

	public function testRenderGroupedInfoLineStillEmitsGroupMetadata(): void {
		$html = $this->write_log_and_render("GDC_INFO_LINE\n", ['loggroup' => '1']);

		$this->assertStringContainsString('"g":{"n":1', $html);
	}

	public function testRenderGroupingToggleIsCheckedOnlyWhenEnabled(): void {
		$off = $this->write_log_and_render("[12-Apr-2026] PHP Warning: boom\n");
		$this->assertStringNotContainsString('checked="checked"', $off);
		$this->assertSame('0', $this->attribute_value($off, 'data-gdc-log-grouped'));

		$_GET = [];
		$on = $this->write_log_and_render("[12-Apr-2026] PHP Warning: boom\n", ['loggroup' => '1']);
		$this->assertMatchesRegularExpression('/id="gdc-log-group"[^>]*checked="checked"/', $on);
	}

	public function testRenderPaginationPreservesGrouping(): void {
		$lines = [];
		for ($i = 1; $i <= 250; $i++) {
			$lines[] = sprintf('[12-Apr-2026 10:00:00 UTC] PHP Warning: unique message %03d', $i);
		}

		$html = $this->write_log_and_render(implode("\n", $lines) . "\n", ['loggroup' => '1']);

		$this->assertStringContainsString('logpage=2', $html);
		$this->assertStringContainsString('loggroup=1', $html);
		$this->assertStringContainsString('1 / 2', $html);
	}

	// -------------------------------------------------------------------------
	// CSV export
	// -------------------------------------------------------------------------

	public function testBuildCsvParsesTimestampSeverityAndLocation(): void {
		$csv = \GDC_Log_Viewer::build_csv([
			'[12-Apr-2026 10:00:00 UTC] PHP Warning: boom in /var/www/html/wp-content/a.php on line 12',
		]);

		$this->assertStringContainsString('"Time (UTC)",Severity,Message,File,Line', $csv);
		$this->assertStringContainsString('"2026-04-12 10:00:00",warning', $csv);
		$this->assertStringContainsString('/var/www/html/wp-content/a.php', $csv);
	}

	public function testCsvUrlCarriesActiveFilters(): void {
		$filters = \GDC_Log_Viewer::normalize_filters([
			'q'        => 'boom',
			'severity' => 'warning',
			'from'     => '2026-04-12',
		]);

		$url = \GDC_Log_Viewer::csv_url($filters);

		$this->assertStringContainsString('log_csv=1', $url);
		$this->assertStringContainsString('logq=boom', $url);
		$this->assertStringContainsString('logsev=warning', $url);
		$this->assertStringContainsString('logfrom=2026-04-12', $url);
		$this->assertStringContainsString('_wpnonce=', $url);
	}

	public function testPageActionsShowCsvExportButtonWhenLogHasLines(): void {
		$this->write_log_and_render("[12-Apr-2026] PHP Warning: boom\n");

		$actions = \GDC_Log_Viewer::page_actions();

		$this->assertStringContainsString('log_csv=1', $actions);
		$this->assertStringContainsString('Export CSV', $actions);
	}

	public function testPageActionsHideCsvExportButtonWhenLogIsEmpty(): void {
		$this->write_log_and_render('');

		$this->assertSame('', \GDC_Log_Viewer::page_actions());
	}

	// -------------------------------------------------------------------------
	// mask_secrets()
	// -------------------------------------------------------------------------

	public function testMaskSecretsMasksAssignmentsAndDefines(): void {
		$masked = \GDC_Log_Viewer::mask_secrets(
			"define( 'DB_PASSWORD', 'hunter2' ); AUTH_KEY = \"abc123\"; API_KEY: 'k-1';"
		);

		$this->assertStringNotContainsString('hunter2', $masked);
		$this->assertStringNotContainsString('abc123', $masked);
		$this->assertStringNotContainsString('k-1', $masked);
		$this->assertSame(3, substr_count($masked, '***'));
	}

	public function testMaskSecretsMasksBearerTokensAndQueryParameters(): void {
		$masked = \GDC_Log_Viewer::mask_secrets(
			'GET https://api.example.com/data?token=abc&plain=visible with Authorization: Bearer eyJhbGciOi.abc'
		);

		$this->assertStringNotContainsString('token=abc', $masked);
		$this->assertStringContainsString('token=***', $masked);
		$this->assertStringContainsString('plain=visible', $masked);
		$this->assertStringNotContainsString('eyJhbGciOi.abc', $masked);
		$this->assertStringContainsString('Bearer ***', $masked);
	}

	public function testMaskSecretsMasksUrlCredentials(): void {
		$masked = \GDC_Log_Viewer::mask_secrets('Request to https://user:pass@example.com/path failed');

		$this->assertStringNotContainsString('user:pass', $masked);
		$this->assertStringContainsString('https://***:***@example.com/path', $masked);
	}

	public function testMaskSecretsLeavesOrdinaryTextUntouched(): void {
		$line = 'Token expired while loading translation, password policy is active';

		$this->assertSame($line, \GDC_Log_Viewer::mask_secrets($line));
	}

	public function testRenderMasksSecrets(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026 10:00:00 UTC] PHP Notice: DB_PASSWORD = 'hunter2'\n"
		);

		$this->assertStringNotContainsString('hunter2', $html);
		$this->assertStringContainsString('***', $html);
	}

	public function testBuildCsvMasksSecrets(): void {
		$csv = \GDC_Log_Viewer::build_csv([
			"[12-Apr-2026 10:00:00 UTC] PHP Notice: DB_PASSWORD = 'hunter2'",
		]);

		$this->assertStringNotContainsString('hunter2', $csv);
		$this->assertStringContainsString('***', $csv);
	}

	public function testFatalHistoryRendersAfterTheLogConsole(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_fatal_history'] = [
			[
				'ts'      => time(),
				'message' => 'Uncaught Error: demo',
				'file'    => '/var/www/html/wp-content/a.php',
				'line'    => 12,
			],
		];

		$html = $this->write_log_and_render("[12-Apr-2026] PHP Warning: boom\n");

		$console = strpos($html, 'id="gdc-log-wrap"');
		$history = strpos($html, 'gdc-fatal-history');

		$this->assertNotFalse($console);
		$this->assertNotFalse($history);
		$this->assertGreaterThan($console, $history, 'Fatal history belongs at the end of the screen.');
		$this->assertStringContainsString('gdc-fatal-history gdc-mt-3h', $html);
	}

	public function testRenderEmptyLogWhenLoggingDisabledExplainsWhy(): void {
		$html = $this->write_log_and_render('', [], ['log_enabled' => 0]);

		$this->assertStringContainsString('Error logging is disabled', $html);
	}

	public function testRenderFallsBackToDefaultRefreshInterval(): void {
		$html = $this->write_log_and_render(
			"[12-Apr-2026] PHP Warning: test\n",
			[],
			['log_refresh_interval' => 99]
		);

		$this->assertMatchesRegularExpression('/"refreshInterval"\s*:\s*5/', $html);
	}

	public function testRenderPaginationShowsPreviousPageAndLineCount(): void {
		$html = $this->write_log_and_render(
			str_repeat("[12-Apr-2026 10:00:00 UTC] PHP Warning: repeated\n", 250),
			['logpage' => 2]
		);

		$this->assertStringContainsString('2 / 2', $html);
		$this->assertStringContainsString('logpage=1', $html);
		$this->assertStringContainsString('250 lines', $html);
	}

	public function testParseLogTimestampFallsBackForUnknownTimezone(): void {
		$timestamp = \GDC_Log_Viewer::parse_log_timestamp('[12-Apr-2026 10:00:00 Not/AZone] message');

		$this->assertSame(gmmktime(10, 0, 0, 4, 12, 2026), $timestamp);
	}

	public function testReadFilteredTailReadsSmallFiles(): void {
		$path = $this->runtimePath('wp-content/tail-small.log');
		file_put_contents($path, "[12-Apr-2026 10:00:00 UTC] PHP Warning: keep\n[12-Apr-2026 10:01:00 UTC] PHP Warning: drop\n");
		$this->refreshOptions(['enabled' => 1, 'log_path' => $path]);

		$method = new \ReflectionMethod(\GDC_Log_Viewer::class, 'read_filtered_tail');
		$lines  = $method->invoke(null, ['q' => 'keep', 'severity' => 'all', 'from' => null, 'to' => null]);

		$this->assertCount(1, $lines);
		$this->assertStringContainsString('keep', $lines[0]);
	}

	public function testReadFilteredTailReadsLargeFiles(): void {
		$path = $this->runtimePath('wp-content/tail-large.log');
		$line = "[12-Apr-2026 10:00:00 UTC] PHP Warning: padding padding padding padding padding\n";
		file_put_contents($path, str_repeat($line, 40000));
		file_put_contents($path, "[12-Apr-2026 11:00:00 UTC] PHP Warning: newest\n", FILE_APPEND);
		$this->refreshOptions(['enabled' => 1, 'log_path' => $path]);

		$method = new \ReflectionMethod(\GDC_Log_Viewer::class, 'read_filtered_tail');
		$lines  = $method->invoke(null, ['q' => 'newest', 'severity' => 'all', 'from' => null, 'to' => null]);

		$this->assertNotEmpty($lines);
		$this->assertStringContainsString('newest', $lines[0]);
	}

	public function testReadFilteredTailReturnsEmptyWhenLogIsMissing(): void {
		$this->refreshOptions(['enabled' => 1, 'log_path' => $this->runtimePath('wp-content/missing-tail.log')]);

		$method = new \ReflectionMethod(\GDC_Log_Viewer::class, 'read_filtered_tail');

		$this->assertSame([], $method->invoke(null, ['q' => '', 'severity' => 'all', 'from' => null, 'to' => null]));
	}

	public function testRenderEmptyStateOffersEnableLoggingWhenCaptureIsOff(): void {
		$this->refreshOptions(['enabled' => 0, 'log_enabled' => 0]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-log-empty-actions', $html);
		$this->assertStringContainsString('Enable logging', $html);
		$this->assertStringContainsString('Send test error', $html);
		$this->assertStringContainsString('disabled="disabled"', $html);
	}

	public function testRenderEmptyStateShowsEnabledTestButtonWhenCaptureIsOn(): void {
		$this->refreshOptions(['enabled' => 1, 'log_enabled' => 1]);

		$path = $this->runtimePath('wp-content/debug.log');
		if (file_exists($path)) {
			unlink($path);
		}

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-log-empty-actions', $html);
		$this->assertStringContainsString('Send test error', $html);
		$this->assertStringNotContainsString('Enable logging', $html);
	}

	public function testRenderMarksOnboardingLogViewed(): void {
		$this->refreshOptions(['enabled' => 1]);

		ob_start();
		\GDC_Log_Viewer::render();
		ob_end_clean();

		$this->assertSame(1, get_option('gdc_onboarding_log_viewed'));
	}

	public function testRenderDoesNotRewriteOnboardingFlagWhenAlreadyViewed(): void {
		$this->refreshOptions(['enabled' => 1]);
		$GLOBALS['gdc_test_state']['options']['gdc_onboarding_log_viewed'] = 1;

		ob_start();
		\GDC_Log_Viewer::render();
		ob_end_clean();

		$this->assertArrayNotHasKey('gdc_onboarding_log_viewed', $this->state('updated_options'));
	}

	public function testAjaxGenerateErrorMarksOnboardingTestDone(): void {
		$this->refreshOptions(['enabled' => 1, 'log_enabled' => 1]);
		$_POST['type']        = 'fatal';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Log_Viewer::ajax_generate_error();
		} catch (\GDC_Test_WpDieException $e) {
			// Expected JSON exit.
		}

		$this->assertTrue($GLOBALS['gdc_test_state']['json_response']['success']);
		$this->assertSame(1, get_option('gdc_onboarding_test_done'));
	}

	private function attribute_value(string $html, string $attribute): string {
		if (preg_match('/' . preg_quote($attribute, '/') . '="([^"]*)"/', $html, $matches)) {
			return $matches[1];
		}

		return '';
	}
}

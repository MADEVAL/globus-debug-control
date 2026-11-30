<?php
declare(strict_types=1);

namespace GDC\Tests;

final class SettingsPortabilityTest extends WordPressTestCase {
	public function testExportPayloadContainsVersionAndOptions(): void {
		$this->refreshOptions(['enabled' => 1, 'log_max_size_mb' => 25]);

		$payload = $this->plugin()->export_payload();

		$this->assertSame('globus-debug-control', $payload['plugin']);
		$this->assertSame(\Globus_Debug_Control::version(), $payload['version']);
		$this->assertArrayHasKey('exported_at', $payload);
		$this->assertSame(25, $payload['options']['log_max_size_mb']);
	}

	public function testSettingsExportUrlCarriesNonce(): void {
		$url = $this->plugin()->settings_export_url();

		$this->assertStringContainsString('gdc_export_settings=1', $url);
		$this->assertStringContainsString('_wpnonce=', $url);
	}

	public function testImportSettingsAppliesKnownOptionsAndIgnoresUnknownOnes(): void {
		$json = (string) wp_json_encode([
			'plugin'  => 'globus-debug-control',
			'options' => [
				'enabled'          => 1,
				'log_max_size_mb'  => 500,
				'unknown_option'   => 'ignored',
			],
		]);

		$result = $this->plugin()->import_settings_json($json);

		$this->assertFalse(is_wp_error($result));
		$this->assertSame(1, $result['enabled']);
		$this->assertSame(100, $result['log_max_size_mb']);
		$this->assertArrayNotHasKey('unknown_option', $result);
	}

	public function testImportSettingsRejectsInvalidJson(): void {
		$result = $this->plugin()->import_settings_json('{broken');

		$this->assertTrue(is_wp_error($result));
		$this->assertSame('gdc_import_invalid', $result->get_error_code());
	}

	public function testImportSettingsRejectsDocumentWithoutOptions(): void {
		$result = $this->plugin()->import_settings_json((string) wp_json_encode(['plugin' => 'globus-debug-control']));

		$this->assertTrue(is_wp_error($result));
		$this->assertSame('gdc_import_invalid', $result->get_error_code());
	}

	public function testImportSettingsRejectsDocumentWithoutKnownOptions(): void {
		$result = $this->plugin()->import_settings_json((string) wp_json_encode(['options' => ['unknown' => 1]]));

		$this->assertTrue(is_wp_error($result));
		$this->assertSame('gdc_import_empty', $result->get_error_code());
	}

	public function testHandleImportRedirectsOnSuccess(): void {
		$json = (string) wp_json_encode(['options' => ['enabled' => 1, 'log_max_size_mb' => 50]]);
		$file = $this->runtimePath('upload-settings.json');
		file_put_contents($file, $json);

		$_FILES['gdc_settings_file'] = [
			'tmp_name' => $file,
			'size'     => filesize($file),
			'error'    => UPLOAD_ERR_OK,
		];
		$_POST['gdc_import_settings'] = '1';
		$_POST['_wpnonce']            = 'test_nonce';

		try {
			$this->plugin()->handle_settings_import();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('gdc_settings_imported=1', $e->location);
		}

		$this->assertSame(50, $this->plugin()->get_options(true)['log_max_size_mb']);
	}

	public function testHandleImportRedirectsOnInvalidDocument(): void {
		$file = $this->runtimePath('upload-settings.json');
		file_put_contents($file, 'not json');

		$_FILES['gdc_settings_file'] = [
			'tmp_name' => $file,
			'size'     => filesize($file),
			'error'    => UPLOAD_ERR_OK,
		];
		$_POST['gdc_import_settings'] = '1';
		$_POST['_wpnonce']            = 'test_nonce';

		try {
			$this->plugin()->handle_settings_import();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('gdc_settings_import_error=invalid', $e->location);
		}
	}

	public function testHandleImportRequiresCapability(): void {
		$file = $this->runtimePath('upload-settings.json');
		file_put_contents($file, (string) wp_json_encode(['options' => ['enabled' => 1]]));

		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		$_FILES['gdc_settings_file'] = [
			'tmp_name' => $file,
			'size'     => filesize($file),
			'error'    => UPLOAD_ERR_OK,
		];
		$_POST['gdc_import_settings'] = '1';
		$_POST['_wpnonce']            = 'test_nonce';

		$this->plugin()->handle_settings_import();

		$this->assertSame(0, $this->plugin()->get_options(true)['enabled']);
	}
}

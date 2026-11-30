<?php
declare(strict_types=1);

namespace GDC\Tests;

final class SiteHealthTest extends WordPressTestCase {
	protected function setUp(): void {
		parent::setUp();
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);
	}

	public function testRegisterTestsAddsEveryTest(): void {
		$tests = \GDC_Site_Health::register_tests([]);

		foreach ([
			'gdc_log_writable',
			'gdc_log_size',
			'gdc_debug_display',
			'gdc_debug_mode',
		] as $slug) {
			$this->assertArrayHasKey($slug, $tests['direct']);
			$this->assertArrayHasKey('label', $tests['direct'][ $slug ]);
			$this->assertIsCallable($tests['direct'][ $slug ]['test']);
		}
	}

	public function testLogWritableIsGoodWhenFileCanBeWritten(): void {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, "line\n");

		$result = \GDC_Site_Health::test_log_writable();

		$this->assertSame('good', $result['status']);
		$this->assertSame('gdc_log_writable', $result['test']);
		$this->assertStringContainsString('writable', strtolower($result['label']));
	}

	public function testLogWritableIsRecommendedWhenDirectoryIsMissing(): void {
		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => 'missing-dir/debug.log',
		]);

		$result = \GDC_Site_Health::test_log_writable();

		$this->assertSame('recommended', $result['status']);
		$this->assertStringContainsString('cannot be written', $result['label']);
	}

	public function testLogSizeIsGoodForSmallFile(): void {
		file_put_contents($this->runtimePath('wp-content/debug.log'), "line\n");

		$result = \GDC_Site_Health::test_log_size();

		$this->assertSame('good', $result['status']);
		$this->assertStringContainsString('reasonable size', $result['label']);
	}

	public function testLogSizeIsRecommendedAboveTenMegabytes(): void {
		$path   = $this->runtimePath('wp-content/debug.log');
		$handle = fopen($path, 'w');
		fseek($handle, 10 * 1024 * 1024 + 100);
		fwrite($handle, "\n");
		fclose($handle);

		$result = \GDC_Site_Health::test_log_size();

		$this->assertSame('recommended', $result['status']);
		$this->assertStringContainsString('larger than 10 MB', $result['label']);
	}

	public function testDebugDisplayWarnsOnlyInProduction(): void {
		$this->assertSame('good', \GDC_Site_Health::test_debug_display('development')['status']);
		$this->assertSame('good', \GDC_Site_Health::test_debug_display('production')['status']);
	}

	public function testDebugModeWarnsInProduction(): void {
		$this->assertSame('recommended', \GDC_Site_Health::test_debug_mode('production')['status']);
		$this->assertSame('good', \GDC_Site_Health::test_debug_mode('development')['status']);
	}

	public function testResultHasSiteHealthShape(): void {
		$result = \GDC_Site_Health::test_log_size();

		$this->assertArrayHasKey('label', $result);
		$this->assertArrayHasKey('status', $result);
		$this->assertArrayHasKey('badge', $result);
		$this->assertArrayHasKey('description', $result);
		$this->assertArrayHasKey('actions', $result);
		$this->assertArrayHasKey('test', $result);
	}
}

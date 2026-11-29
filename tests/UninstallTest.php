<?php
declare(strict_types=1);

namespace GDC\Tests;

final class UninstallTest extends WordPressTestCase {
	public function testUninstallDeletesOptionsAndOwnedMuDropin(): void {
		$path = WPMU_PLUGIN_DIR . '/gdc-early-loader.php';
		file_put_contents($path, "<?php\n/* GLOBUS Debug Control */\n");

		$GLOBALS['gdc_test_state']['options']['globus_debug_control_options'] = ['enabled' => 1];
		$GLOBALS['gdc_test_state']['options']['gdc_options'] = ['enabled' => 1];
		$GLOBALS['gdc_test_state']['options']['gdc_http_log_capturing'] = 1;
		$GLOBALS['gdc_test_state']['options']['gdc_mu_dropin_version'] = '2.3.0';
		$GLOBALS['gdc_test_state']['options']['gdc_last_fatal'] = [
			'ts' => time(), 'message' => 'boom', 'file' => '/x.php', 'line' => 1,
		];
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = [
			['url' => 'https://example.com', 'status' => 200],
		];

		include dirname(__DIR__) . '/globus-debug-control/uninstall.php';

		$this->assertContains('globus_debug_control_options', $this->state('deleted_options'));
		$this->assertContains('gdc_options', $this->state('deleted_options'));
		$this->assertContains('gdc_http_log_capturing', $this->state('deleted_options'));
		$this->assertContains('gdc_mu_dropin_version', $this->state('deleted_options'));
		$this->assertContains('gdc_last_fatal', $this->state('deleted_options'));
		$this->assertArrayNotHasKey('gdc_http_log', $GLOBALS['gdc_test_state']['transients']);
		$this->assertFileDoesNotExist($path);
	}

	public function testUninstallDoesNotDeleteForeignMuDropin(): void {
		$path = WPMU_PLUGIN_DIR . '/gdc-early-loader.php';
		file_put_contents($path, "<?php\n/* Foreign dropin */\n");

		include dirname(__DIR__) . '/globus-debug-control/uninstall.php';

		$this->assertFileExists($path);
		$this->assertNotContains($path, $this->state('deleted_files'));
	}

	public function testUninstallDeletesOwnedMuDropinWithoutWpDeleteFile(): void {
		$path = WPMU_PLUGIN_DIR . '/gdc-early-loader.php';
		file_put_contents($path, "<?php\n/* GLOBUS Debug Control */\n");

		include dirname(__DIR__) . '/globus-debug-control/uninstall.php';

		$this->assertFileDoesNotExist($path);
		$this->assertEmpty(
			$this->state('deleted_files'),
			'uninstall must not rely on wp_delete_file(): it is not loaded in the uninstall context'
		);
	}

	public function testUninstallDeletesCronSourceTransients(): void {
		include dirname(__DIR__) . '/globus-debug-control/uninstall.php';

		$queries = array_filter(
			$this->state('wpdb_queries'),
			static function ( $query ) {
				return false !== strpos( $query, 'gdc_cron_src' ) || false !== strpos( $query, 'LIKE %s' );
			}
		);

		$this->assertNotEmpty( $queries );
	}

	public function testUninstallCleansEverySiteOnMultisite(): void {
		$GLOBALS['gdc_test_state']['is_multisite'] = true;
		$GLOBALS['gdc_test_state']['sites']        = [ 1, 2, 3 ];

		include dirname(__DIR__) . '/globus-debug-control/uninstall.php';

		$this->assertSame( [ 1, 2, 3 ], $this->state('switched_blogs') );
		$this->assertSame( 1, $this->state('blog_id') );
	}
}
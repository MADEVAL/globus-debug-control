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
		$GLOBALS['gdc_test_state']['options']['gdc_cron_log_capturing'] = 1;
		$GLOBALS['gdc_test_state']['options']['gdc_mu_dropin_version'] = '2.3.0';
		$GLOBALS['gdc_test_state']['options']['gdc_last_fatal'] = [
			'ts' => time(), 'message' => 'boom', 'file' => '/x.php', 'line' => 1,
		];
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = [
			['url' => 'https://example.com', 'status' => 200],
		];
		$GLOBALS['gdc_test_state']['transients']['gdc_cron_log'] = [
			['hook' => 'example_hook', 'status' => 'ok'],
		];

		include dirname(__DIR__) . '/globus-debug-control/uninstall.php';

		$this->assertContains('globus_debug_control_options', $this->state('deleted_options'));
		$this->assertContains('gdc_options', $this->state('deleted_options'));
		$this->assertContains('gdc_http_log_capturing', $this->state('deleted_options'));
		$this->assertContains('gdc_cron_log_capturing', $this->state('deleted_options'));
		$this->assertContains('gdc_mu_dropin_version', $this->state('deleted_options'));
		$this->assertContains('gdc_last_fatal', $this->state('deleted_options'));
		$this->assertArrayNotHasKey('gdc_http_log', $GLOBALS['gdc_test_state']['transients']);
		$this->assertArrayNotHasKey('gdc_cron_log', $GLOBALS['gdc_test_state']['transients']);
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

	public function testUninstallRemovesWpConfigBackupsAndKeepsForeignFiles(): void {
		$config_dir = $this->runtimePath('wordpress');

		if (! is_dir($config_dir)) {
			mkdir($config_dir, 0777, true);
		}

		$config     = $config_dir . '/wp-config.php';
		$backup_dir = WP_CONTENT_DIR . '/gdc-backups';

		file_put_contents($config, "<?php\n// config\n");
		file_put_contents($config . '.gdc-backup-20260101-000000', 'legacy backup');

		if (! is_dir($backup_dir)) {
			mkdir($backup_dir, 0777, true);
		}

		file_put_contents($backup_dir . '/wp-config.php.gdc-backup-20260101-000000', 'current backup');
		file_put_contents($backup_dir . '/.htaccess', 'Require all denied');
		file_put_contents($backup_dir . '/index.php', "<?php\n");
		file_put_contents($backup_dir . '/unrelated.txt', 'keep me');

		include dirname(__DIR__) . '/globus-debug-control/uninstall.php';

		$this->assertSame([], glob($config . '.gdc-backup-*') ?: [], 'legacy backups must be deleted');
		$this->assertSame([], glob($backup_dir . '/wp-config.php.gdc-backup-*') ?: [], 'stored backups must be deleted');
		$this->assertFileDoesNotExist($backup_dir . '/.htaccess');
		$this->assertFileDoesNotExist($backup_dir . '/index.php');
		$this->assertFileExists($backup_dir . '/unrelated.txt', 'uninstall must not delete foreign files');

		unlink($backup_dir . '/unrelated.txt');
		\globus_debug_control_remove_wp_config_backups();

		$this->assertDirectoryDoesNotExist($backup_dir, 'the empty plugin directory must be removed');
	}
}
<?php
declare(strict_types=1);

namespace GDC\Tests;

/**
 * Minimal stand-in for WP_Admin_Bar.
 */
final class GDC_Test_Admin_Bar {
	/**
	 * @var array<int, array<string, mixed>>
	 */
	public array $nodes = [];

	/**
	 * @param array<string, mixed> $node Node arguments.
	 */
	public function add_node( array $node ): void {
		$this->nodes[] = $node;
	}

	/**
	 * @return string[]
	 */
	public function node_ids(): array {
		return array_map(
			static function ( array $node ): string {
				return (string) ( $node['id'] ?? '' );
			},
			$this->nodes
		);
	}

	/**
	 * @param string $id Node id.
	 * @return array<string, mixed>|null
	 */
	public function node( string $id ): ?array {
		foreach ( $this->nodes as $node ) {
			if ( ( $node['id'] ?? '' ) === $id ) {
				return $node;
			}
		}

		return null;
	}
}

final class AdminBarTest extends WordPressTestCase {
	protected function setUp(): void {
		parent::setUp();

		$this->refreshOptions([
			'enabled'     => 1,
			'log_enabled' => 1,
			'log_path'    => '',
		]);
		$GLOBALS['gdc_test_state']['is_admin'] = true;
	}

	/**
	 * Writes a log file and returns its absolute path.
	 */
	private function write_log( string $contents ): string {
		$path = $this->runtimePath('wp-content/debug.log');
		file_put_contents($path, $contents);

		return $path;
	}

	public function testAddNodesSkipsFrontendRequests(): void {
		$GLOBALS['gdc_test_state']['is_admin'] = false;
		$bar = new GDC_Test_Admin_Bar();

		\GDC_Admin_Bar::add_nodes($bar);

		$this->assertSame([], $bar->nodes);
	}

	public function testAddNodesRequiresCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can'] = false;
		$bar = new GDC_Test_Admin_Bar();

		\GDC_Admin_Bar::add_nodes($bar);

		$this->assertSame([], $bar->nodes);
	}

	public function testAddNodesBuildsRootStatusAndActions(): void {
		$this->write_log("first line\nsecond line\nthird line\n");
		$GLOBALS['gdc_test_state']['user_meta'][1]['gdc_log_seen_size'] = strlen("first line\n");

		$bar = new GDC_Test_Admin_Bar();
		\GDC_Admin_Bar::add_nodes($bar);

		$this->assertSame(
			[
				'gdc-debug',
				'gdc-debug-status',
				'gdc-debug-open',
				'gdc-debug-download',
				'gdc-debug-clear',
			],
			$bar->node_ids()
		);

		$root = $bar->node('gdc-debug');
		$this->assertStringContainsString('Debug ON', (string) $root['title']);
		$this->assertStringContainsString('gdc-ab-count', (string) $root['title']);
		$this->assertStringContainsString('>2<', (string) $root['title']);

		$status = $bar->node('gdc-debug-status');
		$this->assertStringContainsString('WP_DEBUG: ON', (string) $status['title']);
		$this->assertStringContainsString('Logging active', (string) $status['title']);

		$download = $bar->node('gdc-debug-download');
		$this->assertStringContainsString('gdc_dl=1', (string) $download['href']);
		$this->assertStringContainsString('_wpnonce=', (string) $download['href']);

		$clear = $bar->node('gdc-debug-clear');
		$this->assertStringContainsString('gdc_clear_log_ab=1', (string) $clear['href']);
		$this->assertStringContainsString('_wpnonce=', (string) $clear['href']);
	}

	public function testRootTitleHasNoBadgeWhenThereIsNothingNew(): void {
		$contents = "first\nsecond\n";
		$path     = $this->write_log($contents);
		$GLOBALS['gdc_test_state']['user_meta'][1]['gdc_log_seen_size'] = filesize($path);

		$bar = new GDC_Test_Admin_Bar();
		\GDC_Admin_Bar::add_nodes($bar);

		$this->assertStringNotContainsString('gdc-ab-count', (string) $bar->node('gdc-debug')['title']);
	}

	public function testRootTitleHasNoBadgeBeforeTheLogWasOpened(): void {
		$this->write_log("first\nsecond\n");

		$bar = new GDC_Test_Admin_Bar();
		\GDC_Admin_Bar::add_nodes($bar);

		$this->assertSame(0, \GDC_Log_Viewer::get_new_error_count());
		$this->assertStringNotContainsString('gdc-ab-count', (string) $bar->node('gdc-debug')['title']);
	}

	public function testNewErrorCountIgnoresRotatedFiles(): void {
		$path = $this->write_log("new file\n");
		$GLOBALS['gdc_test_state']['user_meta'][1]['gdc_log_seen_size'] = filesize($path) + 100;

		$this->assertSame(0, \GDC_Log_Viewer::get_new_error_count());
	}

	public function testNewErrorCountIsZeroWithoutLogFile(): void {
		$path = $this->runtimePath('wp-content/debug.log');

		if (file_exists($path)) {
			unlink($path);
		}

		$this->assertSame(0, \GDC_Log_Viewer::get_new_error_count());
	}

	public function testMarkLogSeenStoresCurrentSize(): void {
		$path = $this->write_log("one\ntwo\n");

		\GDC_Log_Viewer::mark_log_seen($path);

		$this->assertSame(filesize($path), (int) $GLOBALS['gdc_test_state']['user_meta'][1]['gdc_log_seen_size']);
	}

	public function testAdminBarClearUrlCarriesNonce(): void {
		$url = \GDC_Log_Viewer::admin_bar_clear_url();

		$this->assertStringContainsString('gdc_clear_log_ab=1', $url);
		$this->assertStringContainsString('_wpnonce=', $url);
	}

	public function testHandleAdminBarClearActionTruncatesTheLog(): void {
		$path = $this->write_log("line one\nline two\n");

		$_GET['gdc_clear_log_ab'] = '1';
		$_GET['_wpnonce']         = 'test_nonce';

		try {
			\GDC_Log_Viewer::handle_admin_bar_clear_action();
		} catch (\GDC_Test_RedirectException $e) {
			$this->assertStringContainsString('cleared=1', $e->location);
		}

		$this->assertSame('', (string) file_get_contents($path));
	}

	public function testHandleAdminBarClearActionRequiresCapability(): void {
		$path = $this->write_log("line one\n");
		$GLOBALS['gdc_test_state']['current_user_can'] = false;

		$_GET['gdc_clear_log_ab'] = '1';
		$_GET['_wpnonce']         = 'test_nonce';

		\GDC_Log_Viewer::handle_admin_bar_clear_action();

		$this->assertSame("line one\n", (string) file_get_contents($path));
	}

	public function testHandleAdminBarClearActionRejectsInvalidNonce(): void {
		$path = $this->write_log("line one\n");
		$GLOBALS['gdc_test_state']['referer_fails'] = true;

		$_GET['gdc_clear_log_ab'] = '1';
		$_GET['_wpnonce']         = 'test_nonce';

		try {
			\GDC_Log_Viewer::handle_admin_bar_clear_action();
			$this->fail('Expected a nonce failure.');
		} catch (\GDC_Test_WpDieException $e) {
			$this->assertSame("line one\n", (string) file_get_contents($path));
		}
	}

	public function testEnqueueAddsBadgeStyles(): void {
		\GDC_Admin_Bar::enqueue();

		$styles = '';
		foreach ($GLOBALS['gdc_test_state']['inline_styles'] as $style) {
			if ('admin-bar' === $style['handle']) {
				$styles .= $style['data'];
			}
		}

		$this->assertStringContainsString('gdc-ab-count', $styles);
	}

	public function testEnqueueSkipsFrontendRequests(): void {
		$GLOBALS['gdc_test_state']['is_admin'] = false;

		\GDC_Admin_Bar::enqueue();

		$this->assertSame([], $GLOBALS['gdc_test_state']['inline_styles']);
	}
}

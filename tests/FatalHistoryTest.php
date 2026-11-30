<?php
declare(strict_types=1);

namespace GDC\Tests;

final class FatalHistoryTest extends WordPressTestCase {
	protected function setUp(): void {
		parent::setUp();
		$this->refreshOptions([
			'enabled'            => 1,
			'fatal_history_days' => 30,
		]);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function history(): array {
		$history = $GLOBALS['gdc_test_state']['options']['gdc_fatal_history'] ?? [];

		return is_array($history) ? $history : [];
	}

	private function fatal(string $message, int $line = 7): array {
		return [
			'type'    => E_ERROR,
			'message' => $message,
			'file'    => '/var/www/html/wp-content/plugin.php',
			'line'    => $line,
		];
	}

	public function testCaptureFatalErrorStoresLastAndHistory(): void {
		$this->plugin()->capture_fatal_error($this->fatal('First fatal'));

		$last    = $GLOBALS['gdc_test_state']['options']['gdc_last_fatal'];
		$history = $this->history();

		$this->assertSame('First fatal', $last['message']);
		$this->assertCount(1, $history);
		$this->assertSame('First fatal', $history[0]['message']);
		$this->assertSame('/var/www/html/wp-content/plugin.php', $history[0]['file']);
		$this->assertSame(7, $history[0]['line']);
	}

	public function testHistoryKeepsNewestFirst(): void {
		$this->plugin()->capture_fatal_error($this->fatal('Older'));
		$this->plugin()->capture_fatal_error($this->fatal('Newer'));

		$history = $this->history();

		$this->assertSame('Newer', $history[0]['message']);
		$this->assertSame('Older', $history[1]['message']);
	}

	public function testRetentionRemovesOldEntries(): void {
		$this->refreshOptions([
			'enabled'            => 1,
			'fatal_history_days' => 1,
		]);

		$GLOBALS['gdc_test_state']['options']['gdc_fatal_history'] = [
			[
				'ts'      => time() - 2 * DAY_IN_SECONDS,
				'message' => 'Too old',
				'file'    => '/old.php',
				'line'    => 1,
			],
		];

		$this->plugin()->capture_fatal_error($this->fatal('Fresh'));

		$history = $this->history();

		$this->assertCount(1, $history);
		$this->assertSame('Fresh', $history[0]['message']);
	}

	public function testZeroRetentionKeepsOldEntries(): void {
		$this->refreshOptions([
			'enabled'            => 1,
			'fatal_history_days' => 0,
		]);

		$GLOBALS['gdc_test_state']['options']['gdc_fatal_history'] = [
			[
				'ts'      => time() - 400 * DAY_IN_SECONDS,
				'message' => 'Ancient',
				'file'    => '/old.php',
				'line'    => 1,
			],
		];

		$this->plugin()->capture_fatal_error($this->fatal('Fresh'));

		$this->assertCount(2, $this->history());
	}

	public function testHistoryIsCappedAtFifty(): void {
		for ($i = 1; $i <= 55; $i++) {
			$this->plugin()->capture_fatal_error($this->fatal('Fatal ' . $i, $i));
		}

		$history = $this->history();

		$this->assertCount(50, $history);
		$this->assertSame('Fatal 55', $history[0]['message']);
	}

	public function testMaybeSyncAddsDropinRecordOnlyOnce(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_last_fatal'] = [
			'ts'      => time(),
			'message' => 'Dropin fatal',
			'file'    => '/dropin.php',
			'line'    => 3,
		];

		$this->plugin()->maybe_sync_fatal_history();
		$this->plugin()->maybe_sync_fatal_history();

		$history = $this->history();

		$this->assertCount(1, $history);
		$this->assertSame('Dropin fatal', $history[0]['message']);
	}

	public function testMaybeSyncIgnoresMissingRecord(): void {
		$this->plugin()->maybe_sync_fatal_history();

		$this->assertSame([], $this->history());
	}

	public function testRenderShowsFatalHistoryTable(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_fatal_history'] = [
			[
				'ts'      => time(),
				'message' => 'Rendered fatal',
				'file'    => '/var/www/html/wp-content/broken.php',
				'line'    => 42,
			],
		];

		ob_start();
		\GDC_Log_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-fatal-history', $html);
		$this->assertStringContainsString('Rendered fatal', $html);
		$this->assertStringContainsString('/var/www/html/wp-content/broken.php:42', $html);
	}
}

<?php
declare(strict_types=1);

namespace GDC\Tests;

final class CronLogTest extends WordPressTestCase {

	protected function setUp(): void {
		parent::setUp();
		\GDC_Cron_Log::reset();
	}

	protected function tearDown(): void {
		\GDC_Cron_Log::reset();
		parent::tearDown();
	}

	private function enableCapture(): void {
		\GDC_Cron_Log::set_capturing( true );
	}

	private function runHook( string $hook, string $source = 'cron' ): void {
		\GDC_Cron_Log::begin_run( $hook, $source );
		\GDC_Cron_Log::end_run();
	}

	/**
	 * Builds one log entry shaped like a recorded run.
	 *
	 * @param array<string, mixed> $overrides Field overrides.
	 * @return array<string, mixed>
	 */
	private function entry( array $overrides = array() ): array {
		return array_merge(
			array(
				'ts'       => time(),
				'hook'     => 'sample_hook',
				'duration' => 0.25,
				'status'   => 'ok',
				'http'     => 0,
				'mail'     => 0,
				'source'   => 'cron',
				'error'    => '',
			),
			$overrides
		);
	}

	private function actionsFor( string $hook ): array {
		return array_values(
			array_filter(
				$this->state( 'actions' ),
				static function ( array $action ) use ( $hook ): bool {
					return $hook === $action['hook'];
				}
			)
		);
	}

	// -------------------------------------------------------------------------
	// Capturing flag and limits
	// -------------------------------------------------------------------------

	public function testCapturingIsOffByDefault(): void {
		$this->assertFalse( \GDC_Cron_Log::is_capturing() );
	}

	public function testSetCapturingStoresAndRemovesTheOption(): void {
		$this->enableCapture();
		$this->assertTrue( \GDC_Cron_Log::is_capturing() );
		$this->assertSame( 1, $this->state( 'options' )['gdc_cron_log_capturing'] );

		\GDC_Cron_Log::set_capturing( false );
		$this->assertFalse( \GDC_Cron_Log::is_capturing() );
		$this->assertContains( 'gdc_cron_log_capturing', $this->state( 'deleted_options' ) );
	}

	public function testMaxEntriesDefaultsToTheSchemaDefault(): void {
		$this->refreshOptions( array() );

		$this->assertSame( 100, \GDC_Cron_Log::max_entries() );
	}

	public function testMaxEntriesClampsToTheAllowedRange(): void {
		$this->refreshOptions( array( 'cron_log_max_entries' => 10 ) );
		$this->assertSame( 50, \GDC_Cron_Log::max_entries() );

		$this->refreshOptions( array( 'cron_log_max_entries' => 5000 ) );
		$this->assertSame( 2000, \GDC_Cron_Log::max_entries() );

		$this->refreshOptions( array( 'cron_log_max_entries' => 250 ) );
		$this->assertSame( 250, \GDC_Cron_Log::max_entries() );
	}

	// -------------------------------------------------------------------------
	// Frames and entries
	// -------------------------------------------------------------------------

	public function testBeginRunIsIgnoredWhileCapturingIsOff(): void {
		\GDC_Cron_Log::begin_run( 'ignored_hook' );
		\GDC_Cron_Log::end_run();

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );
	}

	public function testEndRunWithoutAnOpenFrameDoesNothing(): void {
		$this->enableCapture();

		\GDC_Cron_Log::end_run();

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );
	}

	public function testRunIsStoredWithDurationStatusAndSource(): void {
		$this->enableCapture();
		$before = time();

		\GDC_Cron_Log::begin_run( 'my_hook', 'manual' );
		\GDC_Cron_Log::end_run();

		$log = \GDC_Cron_Log::get_log();

		$this->assertCount( 1, $log );
		$this->assertSame( 'my_hook', $log[0]['hook'] );
		$this->assertSame( 'ok', $log[0]['status'] );
		$this->assertSame( 'manual', $log[0]['source'] );
		$this->assertSame( '', $log[0]['error'] );
		$this->assertSame( 0, $log[0]['http'] );
		$this->assertSame( 0, $log[0]['mail'] );
		$this->assertGreaterThanOrEqual( 0.0, (float) $log[0]['duration'] );
		$this->assertGreaterThanOrEqual( $before, (int) $log[0]['ts'] );
	}

	public function testNestedRunsRecordTheInnerEventFirst(): void {
		$this->enableCapture();

		\GDC_Cron_Log::begin_run( 'outer_hook' );
		\GDC_Cron_Log::begin_run( 'inner_hook' );
		\GDC_Cron_Log::end_run();
		\GDC_Cron_Log::end_run();

		$log = \GDC_Cron_Log::get_log();

		$this->assertCount( 2, $log );
		$this->assertSame( 'outer_hook', $log[0]['hook'] );
		$this->assertSame( 'inner_hook', $log[1]['hook'] );
	}

	public function testHttpAndMailCountersAttachToTheInnermostFrame(): void {
		$this->enableCapture();

		\GDC_Cron_Log::begin_run( 'counter_hook' );
		\GDC_Cron_Log::count_http( null, 'response' );
		\GDC_Cron_Log::count_http( null, 'redirect' );
		\GDC_Cron_Log::count_mail( null, array() );
		\GDC_Cron_Log::end_run();

		$log = \GDC_Cron_Log::get_log();

		$this->assertSame( 1, $log[0]['http'] );
		$this->assertSame( 1, $log[0]['mail'] );
	}

	public function testCountersIgnoreEventsOutsideARun(): void {
		$this->enableCapture();

		\GDC_Cron_Log::count_http();
		\GDC_Cron_Log::count_mail();

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );
	}

	public function testCountMailReturnsTheInputUnchanged(): void {
		$this->assertFalse( \GDC_Cron_Log::count_mail( false ) );
	}

	public function testCountersAreAttachedOnlyOnce(): void {
		$this->enableCapture();

		$this->runHook( 'first' );
		$this->runHook( 'second' );

		$this->assertCount( 1, $this->actionsFor( 'http_api_debug' ) );
		$this->assertCount( 2, \GDC_Cron_Log::get_log() );
	}

	public function testResetClearsTheOpenFrame(): void {
		$this->enableCapture();

		\GDC_Cron_Log::begin_run( 'discarded_hook' );
		\GDC_Cron_Log::reset();
		\GDC_Cron_Log::end_run();

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );
	}

	// -------------------------------------------------------------------------
	// Shutdown flush
	// -------------------------------------------------------------------------

	public function testFlushMarksAnUnfinishedRunAsStopped(): void {
		$this->enableCapture();

		\GDC_Cron_Log::begin_run( 'stopped_hook' );
		\GDC_Cron_Log::flush_incomplete( array( 'type' => E_WARNING, 'message' => 'not fatal' ) );

		$log = \GDC_Cron_Log::get_log();

		$this->assertCount( 1, $log );
		$this->assertSame( 'stopped', $log[0]['status'] );
		$this->assertSame( '', $log[0]['error'] );
	}

	public function testFlushMarksAnUnfinishedRunAsFatalWithTheMessage(): void {
		$this->enableCapture();

		\GDC_Cron_Log::begin_run( 'fatal_hook' );
		\GDC_Cron_Log::flush_incomplete(
			array(
				'type'    => E_ERROR,
				'message' => "  boom \n\n happened ",
			)
		);

		$log = \GDC_Cron_Log::get_log();

		$this->assertSame( 'fatal', $log[0]['status'] );
		$this->assertSame( 'boom happened', $log[0]['error'] );
	}

	public function testFlushTruncatesLongFatalMessages(): void {
		$this->enableCapture();

		\GDC_Cron_Log::begin_run( 'long_hook' );
		\GDC_Cron_Log::flush_incomplete(
			array(
				'type'    => E_ERROR,
				'message' => str_repeat( 'x', 400 ),
			)
		);

		$error = \GDC_Cron_Log::get_log()[0]['error'];

		$this->assertSame( 300, strlen( $error ) );
		$this->assertStringEndsWith( '...', $error );
	}

	public function testFlushRecordsEveryOpenFrame(): void {
		$this->enableCapture();

		\GDC_Cron_Log::begin_run( 'outer_hook' );
		\GDC_Cron_Log::begin_run( 'inner_hook' );
		\GDC_Cron_Log::flush_incomplete( array( 'type' => E_ERROR, 'message' => 'boom' ) );

		$log = \GDC_Cron_Log::get_log();

		$this->assertCount( 2, $log );
		$this->assertSame( 'outer_hook', $log[0]['hook'] );
		$this->assertSame( 'inner_hook', $log[1]['hook'] );
	}

	public function testFlushWithoutOpenFramesDoesNothing(): void {
		\GDC_Cron_Log::flush_incomplete( array( 'type' => E_ERROR, 'message' => 'boom' ) );

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );
	}

	public function testFlushFallsBackToTheLastPhpError(): void {
		$this->enableCapture();

		\GDC_Cron_Log::begin_run( 'shutdown_hook' );
		\GDC_Cron_Log::flush_incomplete();

		$log = \GDC_Cron_Log::get_log();

		$this->assertCount( 1, $log );
		$this->assertContains( $log[0]['status'], array( 'stopped', 'fatal' ) );
	}

	// -------------------------------------------------------------------------
	// Storage
	// -------------------------------------------------------------------------

	public function testLogIsCappedAtTheConfiguredNumberOfEntries(): void {
		$this->refreshOptions( array( 'cron_log_max_entries' => 50 ) );
		$this->enableCapture();

		for ( $i = 0; $i < 55; $i++ ) {
			$this->runHook( 'hook-' . $i );
		}

		$log = \GDC_Cron_Log::get_log();

		$this->assertCount( 50, $log );
		$this->assertSame( 'hook-54', $log[0]['hook'] );
		$this->assertSame( 'hook-5', $log[49]['hook'] );
	}

	public function testStaleLockIsReclaimedAndTheLockIsAlwaysReleased(): void {
		$this->enableCapture();
		$GLOBALS['gdc_test_state']['options']['gdc_cron_log_lock'] = time() - 10;

		$this->runHook( 'lock_hook' );

		$this->assertArrayNotHasKey( 'gdc_cron_log_lock', $this->state( 'options' ) );
		$this->assertContains( 'gdc_cron_log_lock', $this->state( 'deleted_options' ) );
		$this->assertCount( 1, \GDC_Cron_Log::get_log() );
	}

	public function testEntryIsStillStoredWhenAnotherProcessHoldsTheLock(): void {
		$this->enableCapture();
		$lock = time();
		$GLOBALS['gdc_test_state']['options']['gdc_cron_log_lock'] = $lock;

		$this->runHook( 'contended_hook' );

		$this->assertCount( 1, \GDC_Cron_Log::get_log() );
		$this->assertSame( 'contended_hook', \GDC_Cron_Log::get_log()[0]['hook'] );
		$this->assertSame( $lock, $this->state( 'options' )['gdc_cron_log_lock'] );
	}

	public function testClearRemovesTheStoredLog(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_cron_log'] = array( $this->entry() );

		\GDC_Cron_Log::clear();

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );
		$this->assertContains( 'gdc_cron_log', $this->state( 'deleted_transients' ) );
	}

	public function testGetLogFallsBackToAnEmptyArray(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_cron_log'] = 'not an array';

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );
	}

	public function testLastRunByHookKeepsTheNewestEntryPerHook(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_cron_log'] = array(
			$this->entry( array( 'hook' => 'first_hook', 'status' => 'ok' ) ),
			$this->entry( array( 'hook' => 'second_hook', 'status' => 'fatal' ) ),
			$this->entry( array( 'hook' => 'first_hook', 'status' => 'stopped' ) ),
			$this->entry( array( 'hook' => '', 'status' => 'ok' ) ),
		);

		$map = \GDC_Cron_Log::last_run_by_hook();

		$this->assertSame( array( 'first_hook', 'second_hook' ), array_keys( $map ) );
		$this->assertSame( 'ok', $map['first_hook']['status'] );
		$this->assertSame( 'fatal', $map['second_hook']['status'] );
	}

	// -------------------------------------------------------------------------
	// Tracing during WP-Cron
	// -------------------------------------------------------------------------

	public function testMaybeTraceDoesNothingWhileCapturingIsOff(): void {
		$GLOBALS['gdc_test_state']['doing_cron'] = true;
		$GLOBALS['gdc_test_state']['cron_array'] = array(
			time() - 10 => array( 'due_hook' => array( 'k' => array( 'schedule' => 'hourly', 'interval' => 3600, 'args' => array() ) ) ),
		);
		$GLOBALS['wp_filter']['due_hook'] = new \stdClass();

		\GDC_Cron_Log::maybe_trace();

		$this->assertSame( array(), $this->state( 'actions' ) );
	}

	public function testMaybeTraceDoesNothingOutsideCron(): void {
		$this->enableCapture();
		$GLOBALS['gdc_test_state']['doing_cron'] = false;
		$GLOBALS['gdc_test_state']['cron_array'] = array(
			time() - 10 => array( 'due_hook' => array( 'k' => array( 'schedule' => 'hourly', 'interval' => 3600, 'args' => array() ) ) ),
		);
		$GLOBALS['wp_filter']['due_hook'] = new \stdClass();

		\GDC_Cron_Log::maybe_trace();

		$this->assertSame( array(), $this->state( 'actions' ) );
	}

	public function testMaybeTraceDoesNothingWithoutScheduledEvents(): void {
		$this->enableCapture();
		$GLOBALS['gdc_test_state']['doing_cron'] = true;
		$GLOBALS['gdc_test_state']['cron_array'] = array();

		\GDC_Cron_Log::maybe_trace();

		$this->assertSame( array(), $this->state( 'actions' ) );
	}

	public function testMaybeTraceBracketsDueHooksAndRecordsTheRun(): void {
		$this->enableCapture();
		$GLOBALS['gdc_test_state']['doing_cron'] = true;
		$GLOBALS['gdc_test_state']['cron_array'] = array(
			time() - 10 => array( 'due_hook' => array( 'k' => array( 'schedule' => 'hourly', 'interval' => 3600, 'args' => array() ) ) ),
		);
		$GLOBALS['wp_filter']['due_hook'] = new \stdClass();

		\GDC_Cron_Log::maybe_trace();

		$boundaries = $this->actionsFor( 'due_hook' );
		$priorities = array_column( $boundaries, 'priority' );

		$this->assertCount( 2, $boundaries );
		$this->assertContains( -PHP_INT_MAX, $priorities );
		$this->assertContains( PHP_INT_MAX, $priorities );
		$this->assertSame( array( 99, 99 ), array_column( $boundaries, 'accepted_args' ) );

		foreach ( $boundaries as $boundary ) {
			call_user_func( $boundary['callback'] );
		}

		$log = \GDC_Cron_Log::get_log();

		$this->assertCount( 1, $log );
		$this->assertSame( 'due_hook', $log[0]['hook'] );
		$this->assertSame( 'cron', $log[0]['source'] );
		$this->assertSame( 'ok', $log[0]['status'] );
	}

	public function testMaybeTraceSkipsFutureHooksAndDeduplicatesBoundaries(): void {
		$this->enableCapture();
		$GLOBALS['gdc_test_state']['doing_cron'] = true;
		$due = time() - 10;

		$GLOBALS['gdc_test_state']['cron_array'] = array(
			$due          => array(
				'callback_hook' => array( 'k' => array( 'schedule' => 'hourly', 'interval' => 3600, 'args' => array() ) ),
			),
			$due + 5      => array(
				'callback_hook' => array( 'k2' => array( 'schedule' => 'hourly', 'interval' => 3600, 'args' => array( 1 ) ) ),
			),
			time() + 3600 => array(
				'future_hook' => array( 'k' => array( 'schedule' => 'hourly', 'interval' => 3600, 'args' => array() ) ),
			),
		);
		$GLOBALS['wp_filter']['callback_hook'] = new \stdClass();
		$GLOBALS['wp_filter']['future_hook']  = new \stdClass();

		\GDC_Cron_Log::maybe_trace();

		$this->assertCount( 2, $this->actionsFor( 'callback_hook' ) );
		$this->assertSame( array(), $this->actionsFor( 'future_hook' ) );
	}

	public function testOrphanHooksGetBoundariesButRecordNothing(): void {
		$this->enableCapture();
		$GLOBALS['gdc_test_state']['doing_cron'] = true;
		$GLOBALS['gdc_test_state']['cron_array'] = array(
			time() - 10 => array(
				'orphan_hook' => array( 'k' => array( 'schedule' => 'hourly', 'interval' => 3600, 'args' => array() ) ),
			),
		);

		\GDC_Cron_Log::maybe_trace();

		$boundaries = $this->actionsFor( 'orphan_hook' );

		$this->assertCount( 2, $boundaries );

		foreach ( $boundaries as $boundary ) {
			call_user_func( $boundary['callback'] );
		}

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );
	}

	public function testEndRunIgnoresAHookThatNeverStarted(): void {
		$this->enableCapture();

		\GDC_Cron_Log::begin_run( 'outer_hook' );
		\GDC_Cron_Log::end_run( 'other_hook' );

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );

		\GDC_Cron_Log::end_run( 'outer_hook' );

		$this->assertCount( 1, \GDC_Cron_Log::get_log() );
		$this->assertSame( 'outer_hook', \GDC_Cron_Log::get_log()[0]['hook'] );
	}

	// -------------------------------------------------------------------------
	// AJAX
	// -------------------------------------------------------------------------

	public function testAjaxToggleEnablesAndDisablesCapturing(): void {
		$_POST['enabled'] = '1';

		try {
			\GDC_Cron_Log::ajax_toggle();
		} catch ( \GDC_Test_WpDieException $e ) {
		}

		$this->assertTrue( \GDC_Cron_Log::is_capturing() );
		$this->assertTrue( $this->state( 'json_response' )['data']['capturing'] );

		$_POST['enabled'] = '0';

		try {
			\GDC_Cron_Log::ajax_toggle();
		} catch ( \GDC_Test_WpDieException $e ) {
		}

		$this->assertFalse( \GDC_Cron_Log::is_capturing() );
		$this->assertFalse( $this->state( 'json_response' )['data']['capturing'] );
	}

	public function testAjaxToggleRequiresTheManagementCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can'] = false;
		$_POST['enabled']                              = '1';

		try {
			\GDC_Cron_Log::ajax_toggle();
		} catch ( \GDC_Test_WpDieException $e ) {
		}

		$this->assertFalse( \GDC_Cron_Log::is_capturing() );
		$this->assertSame( 403, $this->state( 'json_status' ) );
	}

	public function testAjaxClearRemovesTheLog(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_cron_log'] = array( $this->entry() );

		try {
			\GDC_Cron_Log::ajax_clear();
		} catch ( \GDC_Test_WpDieException $e ) {
		}

		$this->assertSame( array(), \GDC_Cron_Log::get_log() );
		$this->assertTrue( $this->state( 'json_response' )['success'] );
	}

	public function testAjaxClearRequiresTheManagementCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can']           = false;
		$GLOBALS['gdc_test_state']['transients']['gdc_cron_log'] = array( $this->entry() );

		try {
			\GDC_Cron_Log::ajax_clear();
		} catch ( \GDC_Test_WpDieException $e ) {
		}

		$this->assertCount( 1, \GDC_Cron_Log::get_log() );
		$this->assertSame( 403, $this->state( 'json_status' ) );
	}

	public function testRegisterAjaxHooksAddsBothEndpoints(): void {
		\GDC_Cron_Log::register_ajax_hooks();

		$hooks = array_column( $this->state( 'actions' ), 'hook' );

		$this->assertContains( 'wp_ajax_gdc_cron_log_clear', $hooks );
		$this->assertContains( 'wp_ajax_gdc_cron_log_toggle', $hooks );
	}

	// -------------------------------------------------------------------------
	// Manual runs from the Cron Tasks screen
	// -------------------------------------------------------------------------

	public function testRunNowRecordsAManualEntry(): void {
		$this->refreshOptions( array( 'enabled' => 1 ) );
		$this->enableCapture();

		$ts = time() + 600;
		$GLOBALS['gdc_test_state']['cron_array'] = array(
			$ts => array(
				'manual_hook' => array(
					'key' => array(
						'schedule' => 'hourly',
						'interval' => 3600,
						'args'     => array(),
					),
				),
			),
		);

		$_POST['hook']      = 'manual_hook';
		$_POST['timestamp'] = (string) $ts;
		$_POST['args']      = '[]';

		try {
			\GDC_Cron_Viewer::ajax_cron_run();
		} catch ( \GDC_Test_WpDieException $e ) {
		}

		$this->assertContains( 'manual_hook', $this->state( 'did_action' ) );

		$log = \GDC_Cron_Log::get_log();

		$this->assertCount( 1, $log );
		$this->assertSame( 'manual_hook', $log[0]['hook'] );
		$this->assertSame( 'manual', $log[0]['source'] );
		$this->assertSame( 'ok', $log[0]['status'] );
	}

	// -------------------------------------------------------------------------
	// Cron Tasks screen
	// -------------------------------------------------------------------------

	public function testCronViewerRendersTheRunLogControls(): void {
		$GLOBALS['gdc_test_state']['cron_array'] = array();

		ob_start();
		\GDC_Cron_Viewer::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'gdc-cron-log-toggle', $html );
		$this->assertStringContainsString( 'gdcCronLog', $html );
		$this->assertStringContainsString( 'Run logging is paused', $html );
		$this->assertStringNotContainsString( 'gdc-cron-log-clear', $html );
		$this->assertStringNotContainsString( 'gdc-runs-table', $html );
	}

	public function testCronViewerEmptyStateWhileRecording(): void {
		$this->enableCapture();
		$GLOBALS['gdc_test_state']['cron_array'] = array();

		ob_start();
		\GDC_Cron_Viewer::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'No cron runs recorded yet', $html );
		$this->assertStringNotContainsString( 'gdc-cron-log-clear', $html );
	}

	public function testCronViewerRendersRunRowsWithCountsAndStatuses(): void {
		$GLOBALS['gdc_test_state']['cron_array'] = array();
		$GLOBALS['gdc_test_state']['transients']['gdc_cron_log'] = array(
			$this->entry(
				array(
					'hook'   => 'failing_hook',
					'status' => 'fatal',
					'duration' => 1.234,
					'http'   => 2,
					'mail'   => 1,
					'error'  => 'Allowed memory size exhausted',
				)
			),
			$this->entry(
				array(
					'hook'   => 'manual_hook',
					'status' => 'stopped',
					'source' => 'manual',
					'duration' => 0.5,
				)
			),
			$this->entry(
				array(
					'hook'   => 'healthy_hook',
					'status' => 'ok',
					'duration' => 0.01,
				)
			),
		);

		ob_start();
		\GDC_Cron_Viewer::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'gdc-runs-table', $html );
		$this->assertStringContainsString( 'gdc-cron-log-clear', $html );
		$this->assertStringContainsString( 'failing_hook', $html );
		$this->assertStringContainsString( 'gdc-run-failed', $html );
		$this->assertStringContainsString( 'gdc-run-error', $html );
		$this->assertStringContainsString( 'Allowed memory size exhausted', $html );
		$this->assertStringContainsString( '1.234s', $html );
		$this->assertStringContainsString( '0.500s', $html );
		$this->assertStringContainsString( 'fatal', $html );
		$this->assertStringContainsString( 'stopped', $html );
		$this->assertStringContainsString( 'gdc-chip--green">ok</span>', $html );
		$this->assertStringContainsString( 'manual', $html );
		$this->assertMatchesRegularExpression( '/gdc-fs-2xs">2<\/td>/', $html );
		$this->assertMatchesRegularExpression( '/gdc-fs-2xs">1<\/td>/', $html );
	}

	public function testCronViewerShowsTheLastRunBadgePerHook(): void {
		$ts = time() + 3600;
		$GLOBALS['gdc_test_state']['cron_array'] = array(
			$ts => array(
				'badge_hook' => array(
					'key' => array(
						'schedule' => 'hourly',
						'interval' => 3600,
						'args'     => array(),
					),
				),
			),
		);
		$GLOBALS['gdc_test_state']['transients']['gdc_cron_log'] = array(
			$this->entry( array( 'hook' => 'badge_hook', 'status' => 'fatal' ) ),
		);

		ob_start();
		\GDC_Cron_Viewer::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'gdc-run-badge', $html );
		$this->assertStringContainsString( 'gdc-chip--red', $html );
	}
}

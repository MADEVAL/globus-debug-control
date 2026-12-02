<?php
declare(strict_types=1);

namespace GDC\Tests;

final class HttpLogTest extends WordPressTestCase {

	// -------------------------------------------------------------------------
	// is_capturing() / set_capturing()
	// -------------------------------------------------------------------------

	public function testIsCapturingReturnsFalseByDefault(): void {
		$this->assertFalse(\GDC_Http_Log::is_capturing());
	}

	public function testSetCapturingEnablesOption(): void {
		\GDC_Http_Log::set_capturing(true);

		$this->assertTrue(\GDC_Http_Log::is_capturing());
		$this->assertArrayHasKey('gdc_http_log_capturing', $GLOBALS['gdc_test_state']['updated_options']);
	}

	public function testSetCapturingDisablesOption(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_http_log_capturing'] = 1;

		\GDC_Http_Log::set_capturing(false);

		$this->assertFalse(\GDC_Http_Log::is_capturing());
		$this->assertContains('gdc_http_log_capturing', $GLOBALS['gdc_test_state']['deleted_options']);
	}

	// -------------------------------------------------------------------------
	// get_log()
	// -------------------------------------------------------------------------

	public function testGetLogReturnsEmptyArrayWhenNoTransient(): void {
		$this->assertSame([], \GDC_Http_Log::get_log());
	}

	public function testGetLogReturnsStoredEntries(): void {
		$entries = [
			['ts' => time(), 'method' => 'GET', 'url' => 'https://example.com', 'status' => 200, 'error' => ''],
		];
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = $entries;

		$log = \GDC_Http_Log::get_log();

		$this->assertCount(1, $log);
		$this->assertSame('GET', $log[0]['method']);
		$this->assertSame(200, $log[0]['status']);
	}

	// -------------------------------------------------------------------------
	// on_request()
	// -------------------------------------------------------------------------

	public function testOnRequestCapturesSuccessfulEntry(): void {
		$response = ['response' => ['code' => 200, 'message' => 'OK']];
		$args     = ['method' => 'POST'];

		\GDC_Http_Log::on_request($response, 'response', 'WP_Http', $args, 'https://api.example.com/data');

		$log = \GDC_Http_Log::get_log();

		$this->assertCount(1, $log);
		$this->assertSame('POST', $log[0]['method']);
		$this->assertSame('https://api.example.com/data', $log[0]['url']);
		$this->assertSame(200, $log[0]['status']);
		$this->assertSame('', $log[0]['error']);
	}

	public function testOnRequestCapturesWpError(): void {
		$response = new \WP_Error('http_request_failed', 'Connection timed out');
		$args     = ['method' => 'GET'];

		\GDC_Http_Log::on_request($response, 'response', 'WP_Http', $args, 'https://slow.example.com');

		$log = \GDC_Http_Log::get_log();

		$this->assertCount(1, $log);
		$this->assertSame(0, $log[0]['status']);
		$this->assertSame('Connection timed out', $log[0]['error']);
	}

	public function testOnRequestIgnoresNonResponseContext(): void {
		$response = ['response' => ['code' => 301]];
		$args     = ['method' => 'GET'];

		\GDC_Http_Log::on_request($response, 'redirect', 'WP_Http', $args, 'https://example.com');

		$this->assertSame([], \GDC_Http_Log::get_log());
	}

	public function testOnRequestDefaultsToGetMethod(): void {
		$response = ['response' => ['code' => 200]];

		\GDC_Http_Log::on_request($response, 'response', 'WP_Http', [], 'https://example.com');

		$log = \GDC_Http_Log::get_log();

		$this->assertSame('GET', $log[0]['method']);
	}

	public function testOnRequestLimitsToMaxEntries(): void {
		$max      = \GDC_Http_Log::max_entries();
		$response = ['response' => ['code' => 200]];
		$args     = ['method' => 'GET'];

		// Pre-fill with MAX_ENTRIES entries.
		$existing = [];
		for ($i = 0; $i < $max; $i++) {
			$existing[] = ['ts' => time(), 'method' => 'GET', 'url' => "https://example.com/$i", 'status' => 200, 'error' => ''];
		}
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = $existing;

		// Add one more.
		\GDC_Http_Log::on_request($response, 'response', 'WP_Http', $args, 'https://new.example.com');

		$log = \GDC_Http_Log::get_log();

		$this->assertCount($max, $log);
		// New entry is at the front.
		$this->assertSame('https://new.example.com', $log[0]['url']);
	}

	public function testOnRequestPrependsNewestFirst(): void {
		$response = ['response' => ['code' => 200]];
		$args     = ['method' => 'GET'];

		\GDC_Http_Log::on_request($response, 'response', 'WP_Http', $args, 'https://first.example.com');
		\GDC_Http_Log::on_request($response, 'response', 'WP_Http', $args, 'https://second.example.com');

		$log = \GDC_Http_Log::get_log();

		$this->assertSame('https://second.example.com', $log[0]['url']);
		$this->assertSame('https://first.example.com', $log[1]['url']);
	}

	public function testOnRequestStoresTransportClass(): void {
		$response = ['response' => ['code' => 200]];
		$args     = ['method' => 'GET'];

		\GDC_Http_Log::on_request($response, 'response', 'WP_Http_Curl', $args, 'https://example.com');

		$log = \GDC_Http_Log::get_log();
		$this->assertSame('WP_Http_Curl', $log[0]['transport']);
	}

	public function testOnRequestRecordsDurationWhenStarted(): void {
		$response = ['response' => ['code' => 200]];
		$args     = ['method' => 'GET'];
		$url      = 'https://example.com';

		\GDC_Http_Log::record_start_time(false, $args, $url);
		usleep(1000);
		\GDC_Http_Log::on_request($response, 'response', 'WP_Http', $args, $url);

		$log = \GDC_Http_Log::get_log();
		$this->assertArrayHasKey('duration', $log[0]);
		$this->assertGreaterThan(0.0, $log[0]['duration']);
	}

	public function testOnRequestDurationIsNullWhenNoStartRecorded(): void {
		$response = ['response' => ['code' => 200]];
		$args     = ['method' => 'GET'];

		\GDC_Http_Log::on_request($response, 'response', 'WP_Http', $args, 'https://example.com');

		$log = \GDC_Http_Log::get_log();
		$this->assertNull($log[0]['duration']);
	}

	public function testMaskUrlMasksSensitiveQueryParams(): void {
		$url = 'https://api.example.com/v1?key=abc123&token=xyz&plain=visible&access_token=secret';

		$masked = \GDC_Http_Log::mask_url($url);

		$this->assertStringContainsString('key=***', $masked);
		$this->assertStringContainsString('token=***', $masked);
		$this->assertStringContainsString('access_token=***', $masked);
		$this->assertStringContainsString('plain=visible', $masked);
		$this->assertStringNotContainsString('abc123', $masked);
	}

	public function testMaskUrlLeavesUrlWithoutQueryUntouched(): void {
		$this->assertSame('https://example.com/path', \GDC_Http_Log::mask_url('https://example.com/path'));
	}

	public function testOnRequestStoresMaskedUrl(): void {
		$response = ['response' => ['code' => 200]];
		$args     = ['method' => 'GET'];

		\GDC_Http_Log::on_request($response, 'response', 'WP_Http', $args, 'https://api.example.com?api_key=super-secret');

		$log = \GDC_Http_Log::get_log();
		$this->assertStringNotContainsString('super-secret', $log[0]['url']);
		$this->assertStringContainsString('api_key=***', $log[0]['url']);
	}

	// -------------------------------------------------------------------------
	// ajax_clear()
	// -------------------------------------------------------------------------

	public function testAjaxClearDeletesTransient(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = [
			['ts' => time(), 'method' => 'GET', 'url' => 'https://x.com', 'status' => 200, 'error' => ''],
		];
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Http_Log::ajax_clear();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$this->assertTrue($GLOBALS['gdc_test_state']['json_response']['success']);
		$this->assertArrayNotHasKey('gdc_http_log', $GLOBALS['gdc_test_state']['transients']);
	}

	public function testAjaxClearForbiddenWithoutCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can'] = false;
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Http_Log::ajax_clear();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$this->assertFalse($GLOBALS['gdc_test_state']['json_response']['success']);
	}

	// -------------------------------------------------------------------------
	// ajax_toggle()
	// -------------------------------------------------------------------------

	public function testAjaxToggleEnablesCapturing(): void {
		$_POST['enabled']     = '1';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Http_Log::ajax_toggle();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
		$this->assertTrue($response['data']['capturing']);
		$this->assertTrue(\GDC_Http_Log::is_capturing());
	}

	public function testAjaxToggleDisablesCapturing(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_http_log_capturing'] = 1;
		$_POST['enabled']     = '0';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Http_Log::ajax_toggle();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];
		$this->assertTrue($response['success']);
		$this->assertFalse($response['data']['capturing']);
		$this->assertFalse(\GDC_Http_Log::is_capturing());
	}

	public function testAjaxToggleForbiddenWithoutCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can'] = false;
		$_POST['enabled']     = '1';
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Http_Log::ajax_toggle();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$this->assertFalse($GLOBALS['gdc_test_state']['json_response']['success']);
	}

	// -------------------------------------------------------------------------
	// render()
	// -------------------------------------------------------------------------

	public function testRenderShowsEmptyStateWhenNotCapturing(): void {
		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-empty-state', $html);
		$this->assertStringContainsString('Start capturing', $html);
	}

	public function testRenderUsesBalancedSummaryGrid(): void {
		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'gdc-grid gdc-grid--2', $html );
		$this->assertStringContainsString( 'gdc-workbench', $html );
		$this->assertStringContainsString( 'gdc-filterbar', $html );
		$this->assertStringNotContainsString( 'gdc-grid--auto', $html );
	}

	public function testRenderShowsTableWhenLogHasEntries(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = [
			['ts' => time(), 'method' => 'GET', 'url' => 'https://api.example.com', 'status' => 200, 'error' => ''],
			['ts' => time(), 'method' => 'POST', 'url' => 'https://auth.example.com', 'status' => 401, 'error' => ''],
		];

		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-http-table', $html);
		$this->assertStringContainsString('https://api.example.com', $html);
		$this->assertStringContainsString('gdc-http-status-2xx', $html);
		$this->assertStringContainsString('gdc-http-status-4xx', $html);
	}

	public function testRenderShowsClearButtonWhenLogNotEmpty(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = [
			['ts' => time(), 'method' => 'GET', 'url' => 'https://example.com', 'status' => 200, 'error' => ''],
		];

		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-http-clear', $html);
	}

	public function testRenderDoesNotShowClearButtonWhenLogEmpty(): void {
		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringNotContainsString('gdc-http-clear', $html);
	}

	public function testRenderShowsCapturingStatusInCard(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_http_log_capturing'] = 1;

		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('Capturing', $html);
		$this->assertStringContainsString('Stop capturing', $html);
	}

	public function testRenderShowsTransportAndDurationColumns(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = [
			['ts' => time(), 'method' => 'GET', 'url' => 'https://api.example.com', 'status' => 200, 'error' => '', 'transport' => 'WP_Http_Curl', 'duration' => 0.25],
		];

		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<th class="gdc-col-duration">Duration<\/th>/', $html );
		$this->assertMatchesRegularExpression( '/<td class="gdc-col-duration">\s*<span class="gdc-dim gdc-fs-2xs gdc-http-duration">0\.250s<\/span>/', $html );
		$this->assertStringContainsString('WP_Http_Curl', $html);
	}

	public function testRenderShowsDashForUnknownDuration(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = [
			['ts' => time(), 'method' => 'GET', 'url' => 'https://api.example.com', 'status' => 200, 'error' => '', 'transport' => 'WP_Http_Curl', 'duration' => null],
		];

		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '/<td class="gdc-col-duration">\s*<span class="gdc-dim">&mdash;<\/span>/', $html );
		$this->assertStringNotContainsString( '0.000s', $html );
	}

	public function testRenderStatusCodeClassification(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = [
			['ts' => time(), 'method' => 'GET', 'url' => 'https://a.com', 'status' => 500, 'error' => 'Server Error'],
			['ts' => time(), 'method' => 'GET', 'url' => 'https://b.com', 'status' => 301, 'error' => ''],
			['ts' => time(), 'method' => 'GET', 'url' => 'https://c.com', 'status' => 0,   'error' => 'Timeout'],
		];

		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'gdc-http-status-5xx', $html );
		$this->assertStringContainsString( 'gdc-http-status-3xx', $html );
		$this->assertStringContainsString( 'gdc-http-status-err', $html );
	}

	public function testSameUrlRequestsKeepSeparateDurations(): void {
		$url      = 'https://api.example.com/same';
		$response = [ 'response' => [ 'code' => 200 ] ];

		\GDC_Http_Log::record_start_time( false, [], $url );
		usleep( 1000 );
		\GDC_Http_Log::record_start_time( false, [], $url );
		usleep( 1000 );

		\GDC_Http_Log::on_request( $response, 'response', 'WP_Http', [], $url );
		\GDC_Http_Log::on_request( $response, 'response', 'WP_Http', [], $url );

		$log = \GDC_Http_Log::get_log();

		$this->assertGreaterThan( 0.0, $log[0]['duration'] );
		$this->assertGreaterThan( 0.0, $log[1]['duration'] );
	}

	public function testOnRequestReleasesWriteLock(): void {
		\GDC_Http_Log::on_request( [ 'response' => [ 'code' => 200 ] ], 'response', 'WP_Http', [], 'https://lock.example.com' );

		$this->assertArrayNotHasKey( 'gdc_http_log_lock', $GLOBALS['gdc_test_state']['options'] );
	}

	public function testOnRequestReclaimsStaleLock(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_http_log_lock'] = time() - 30;

		\GDC_Http_Log::on_request( [ 'response' => [ 'code' => 200 ] ], 'response', 'WP_Http', [], 'https://stale.example.com' );

		$this->assertArrayNotHasKey( 'gdc_http_log_lock', $GLOBALS['gdc_test_state']['options'] );
		$this->assertCount( 1, \GDC_Http_Log::get_log() );
	}

	// -------------------------------------------------------------------------
	// max_entries()
	// -------------------------------------------------------------------------

	public function testMaxEntriesDefaultsToHundred(): void {
		$this->assertSame(100, \GDC_Http_Log::max_entries());
	}

	public function testMaxEntriesClampsConfiguredValue(): void {
		$this->refreshOptions(['http_log_max_entries' => 10]);
		$this->assertSame(50, \GDC_Http_Log::max_entries());

		$this->refreshOptions(['http_log_max_entries' => 5000]);
		$this->assertSame(2000, \GDC_Http_Log::max_entries());

		$this->refreshOptions(['http_log_max_entries' => 250]);
		$this->assertSame(250, \GDC_Http_Log::max_entries());
	}

	public function testOnRequestHonoursConfiguredLimit(): void {
		$this->refreshOptions(['http_log_max_entries' => 50]);

		$existing = [];
		for ($i = 0; $i < 50; $i++) {
			$existing[] = ['ts' => time(), 'method' => 'GET', 'url' => "https://example.com/$i", 'status' => 200, 'error' => ''];
		}
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = $existing;

		\GDC_Http_Log::on_request(['response' => ['code' => 200]], 'response', 'WP_Http', [], 'https://new.example.com');

		$log = \GDC_Http_Log::get_log();
		$this->assertCount(50, $log);
		$this->assertSame('https://new.example.com', $log[0]['url']);
	}

	// -------------------------------------------------------------------------
	// filter_entries() / normalize_filters()
	// -------------------------------------------------------------------------

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function sample_entries(): array {
		return [
			['ts' => gmmktime(12, 0, 0, 4, 12, 2026), 'method' => 'GET', 'url' => 'https://api.example.com/a', 'status' => 200, 'error' => ''],
			['ts' => gmmktime(11, 0, 0, 4, 12, 2026), 'method' => 'POST', 'url' => 'https://auth.example.org/login', 'status' => 401, 'error' => ''],
			['ts' => gmmktime(10, 0, 0, 4, 13, 2026), 'method' => 'GET', 'url' => 'https://slow.example.net', 'status' => 0, 'error' => 'Timeout'],
		];
	}

	public function testFilterEntriesByQueryMatchesUrlAndError(): void {
		$this->assertCount(1, \GDC_Http_Log::filter_entries($this->sample_entries(), ['q' => 'auth', 'status' => 'all', 'from' => null, 'to' => null]));
		$this->assertCount(1, \GDC_Http_Log::filter_entries($this->sample_entries(), ['q' => 'timeout', 'status' => 'all', 'from' => null, 'to' => null]));
	}

	public function testFilterEntriesByStatusBucket(): void {
		$entries = $this->sample_entries();

		$this->assertCount(1, \GDC_Http_Log::filter_entries($entries, ['q' => '', 'status' => '2xx', 'from' => null, 'to' => null]));
		$this->assertCount(1, \GDC_Http_Log::filter_entries($entries, ['q' => '', 'status' => '4xx', 'from' => null, 'to' => null]));
		$this->assertCount(1, \GDC_Http_Log::filter_entries($entries, ['q' => '', 'status' => 'error', 'from' => null, 'to' => null]));
	}

	public function testFilterEntriesByDateRange(): void {
		$entries = $this->sample_entries();
		$filters = \GDC_Http_Log::normalize_filters(['from' => '2026-04-12', 'to' => '2026-04-12']);

		$this->assertCount(2, \GDC_Http_Log::filter_entries($entries, $filters));
	}

	public function testFilterEntriesCombinesQueryAndStatus(): void {
		$filters = \GDC_Http_Log::normalize_filters(['q' => 'example', 'status' => '4xx']);

		$this->assertCount(1, \GDC_Http_Log::filter_entries($this->sample_entries(), $filters));
	}

	public function testNormalizeFiltersRejectsInvalidValues(): void {
		$filters = \GDC_Http_Log::normalize_filters(['status' => '9xx', 'from' => '2026-02-30', 'to' => 'nope']);

		$this->assertSame('all', $filters['status']);
		$this->assertNull($filters['from']);
		$this->assertNull($filters['to']);
	}

	public function testNormalizeFiltersSwapsReversedRange(): void {
		$filters = \GDC_Http_Log::normalize_filters(['from' => '2026-04-13', 'to' => '2026-04-12']);

		$this->assertSame('2026-04-12', gmdate('Y-m-d', $filters['from']));
		$this->assertSame('2026-04-13', gmdate('Y-m-d', $filters['to']));
	}

	public function testFiltersActiveDetectsEveryField(): void {
		$this->assertFalse(\GDC_Http_Log::filters_active(\GDC_Http_Log::normalize_filters([])));
		$this->assertTrue(\GDC_Http_Log::filters_active(\GDC_Http_Log::normalize_filters(['q' => 'x'])));
		$this->assertTrue(\GDC_Http_Log::filters_active(\GDC_Http_Log::normalize_filters(['status' => '5xx'])));
		$this->assertTrue(\GDC_Http_Log::filters_active(\GDC_Http_Log::normalize_filters(['from' => '2026-04-12'])));
	}

	// -------------------------------------------------------------------------
	// CSV export
	// -------------------------------------------------------------------------

	public function testBuildCsvWritesHeaderAndEscapesValues(): void {
		$csv = \GDC_Http_Log::build_csv([
			[
				'ts'        => gmmktime(12, 0, 0, 4, 12, 2026),
				'method'    => 'GET',
				'url'       => 'https://example.test/a,b"c',
				'status'    => 200,
				'duration'  => 0.25,
				'transport' => 'WP_Http_Curl',
				'error'     => '',
			],
		]);

		$this->assertStringContainsString('"Time (UTC)",Method,URL,Status,"Duration (s)",Transport,Error', $csv);
		$this->assertStringContainsString('"https://example.test/a,b""c"', $csv);
		$this->assertStringContainsString('"2026-04-12 12:00:00",GET', $csv);
	}

	public function testCsvUrlCarriesFiltersAndNonce(): void {
		$url = \GDC_Http_Log::csv_url(\GDC_Http_Log::normalize_filters(['q' => 'api', 'status' => '5xx']));

		$this->assertStringContainsString('http_csv=1', $url);
		$this->assertStringContainsString('httpq=api', $url);
		$this->assertStringContainsString('httpstatus=5xx', $url);
		$this->assertStringContainsString('_wpnonce=', $url);
	}

	// -------------------------------------------------------------------------
	// Render: filters
	// -------------------------------------------------------------------------

	public function testRenderOutputsHttpFilterControls(): void {
		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-http-search', $html);
		$this->assertStringContainsString('gdc-http-status', $html);
		$this->assertStringContainsString('gdc-http-from', $html);
		$this->assertStringContainsString('gdc-http-to', $html);
		$this->assertStringContainsString('name="httpq"', $html);
		$this->assertStringContainsString('name="httpstatus"', $html);
	}

	public function testRenderShowsOnlyMatchingEntries(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = $this->sample_entries();
		$_GET['httpq'] = 'auth';

		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('https://auth.example.org/login', $html);
		$this->assertStringNotContainsString('https://api.example.com/a', $html);
		$this->assertStringContainsString('1 of 3 match', $html);
	}

	public function testRenderShowsNoMatchStateAndReset(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = $this->sample_entries();
		$_GET['httpq'] = 'no-such-host';

		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('No captured requests match the current filters.', $html);
		$this->assertStringContainsString('Reset filters', $html);
	}

	public function testPageActionsShowCsvLinkWithActiveFilters(): void {
		$GLOBALS['gdc_test_state']['transients']['gdc_http_log'] = $this->sample_entries();
		$_GET['httpstatus'] = '4xx';

		$actions = \GDC_Http_Log::page_actions();

		$this->assertStringContainsString('http_csv=1', $actions);
		$this->assertStringContainsString('Export CSV', $actions);
		$this->assertStringContainsString('httpstatus=4xx', $actions);

		unset( $_GET['httpstatus'] );
	}

	public function testPageActionsHideCsvLinkWithoutEntries(): void {
		$this->assertSame('', \GDC_Http_Log::page_actions());
	}

	public function testRenderShowsConfiguredLimitInToolbar(): void {
		$this->refreshOptions(['http_log_max_entries' => 250]);

		ob_start();
		\GDC_Http_Log::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('capped at 250 entries', $html);
	}

	public function testFilterEntriesHonoursDateRange(): void {
		$entries = $this->sample_entries();
		$future  = max(array_column($entries, 'ts')) + 60;
		$past    = min(array_column($entries, 'ts')) - 60;

		$this->assertCount(0, \GDC_Http_Log::filter_entries($entries, ['q' => '', 'status' => 'all', 'from' => $future, 'to' => null]));
		$this->assertCount(0, \GDC_Http_Log::filter_entries($entries, ['q' => '', 'status' => 'all', 'from' => null, 'to' => $past]));
	}

	public function testCsvUrlCarriesDateRange(): void {
		$url = \GDC_Http_Log::csv_url([
			'q'      => '',
			'status' => 'all',
			'from'   => gmmktime(0, 0, 0, 4, 12, 2026),
			'to'     => gmmktime(0, 0, 0, 4, 13, 2026),
		]);

		$this->assertStringContainsString('httpfrom=2026-04-12', $url);
		$this->assertStringContainsString('httpto=2026-04-13', $url);
	}

	public function testStatusMatchesUnknownBucketDefaultsToTrue(): void {
		$method = new \ReflectionMethod(\GDC_Http_Log::class, 'status_matches');

		$this->assertTrue($method->invoke(null, 200, 'weird'));
	}

	public function testAcquireLockReturnsFalseWhenLockIsFresh(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_http_log_lock'] = time();

		$method = new \ReflectionMethod(\GDC_Http_Log::class, 'acquire_lock');

		$this->assertFalse($method->invoke(null));
	}
}

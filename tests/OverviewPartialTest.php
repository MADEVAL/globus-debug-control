<?php
/**
 * Render tests for the populated Overview partial.
 *
 * @package GlobusDebugControl
 */

declare(strict_types=1);

namespace GDC\Tests;

/**
 * Covers the data-driven branches of overview-tab.php.
 */
final class OverviewPartialTest extends WordPressTestCase {

	/**
	 * Renders the partial with the supplied data.
	 *
	 * @param array<string, mixed> $data Overview data.
	 * @return string
	 */
	private function renderPartial( array $data ): string {
		$gdc         = $data;
		$gdc_version = '2.5.0';

		$GLOBALS['wp_version'] = '7.1.4';

		ob_start();
		include GDC_INCLUDES . '/ui/partials/overview-tab.php';

		return (string) ob_get_clean();
	}

	/**
	 * Fully populated fixture.
	 *
	 * @return array<string, mixed>
	 */
	private function data(): array {
		return array(
			'options'    => array( 'enabled' => 1 ),
			'suppressed' => 2,
			'health'     => array(
				'score'     => 75,
				'label'     => 'Almost ready',
				'active'    => 1,
				'disabled'  => 1,
				'attention' => 1,
				'groups'    => array(
					array(
						'title' => 'Runtime',
						'items' => array(
							array( 'state' => 'ok', 'label' => 'Ready item', 'hint' => '', 'link' => 'https://example.test/a' ),
							array( 'state' => 'warn', 'label' => 'Warn item', 'hint' => 'Fix me', 'link' => 'https://example.test/b' ),
							array( 'state' => 'off', 'label' => 'Plain item', 'hint' => '', 'link' => '' ),
						),
					),
				),
			),
			'log'        => array(
				'path'     => '/var/www/html/wp-content/debug.log',
				'exists'   => true,
				'size'     => 4096,
				'lines'    => 12,
				'partial'  => true,
				'severity' => array( 'fatal' => 1, 'warning' => 2, 'notice' => 3 ),
				'writable' => true,
			),
			'cron'       => array(
				'orphans'      => 0,
				'unique_hooks' => 3,
			),
			'transients' => array(
				'expired' => 0,
				'total'   => 4,
			),
			'autoload'   => array(
				'total_size' => 2048,
				'count'      => 4,
			),
			'mu'         => array( 'installed' => true ),
			'wp_config'  => array(
				'wp_debug'         => true,
				'wp_debug_log'     => true,
				'wp_debug_display' => false,
				'writable'         => true,
			),
			'is_api'     => false,
			'system'     => array(
				'server_software'    => 'Apache/2.4',
				'error_reporting'    => '32767',
				'display_errors'     => '1',
				'log_errors'         => '1',
				'memory_limit'       => '256M',
				'max_execution_time' => '30',
			),
			'last_fatal' => array(
				'ts'      => time(),
				'message' => 'Uncaught Error: demo',
				'file'    => '/var/www/html/wp-content/a.php',
				'line'    => 12,
			),
			'onboarding' => array(
				'visible'      => false,
				'capture_done' => true,
				'test_done'    => false,
				'log_viewed'   => false,
			),
			'charts'     => array(
				'cron'     => array(
					'labels' => array( '10:00', '13:00' ),
					'values' => array( 1, 2 ),
				),
				'autoload' => array(
					'labels' => array( 'option_a', 'option_b' ),
					'values' => array( 3.2, 1.4 ),
				),
			),
		);
	}

	public function testPopulatedPartialRendersAllSections(): void {
		$html = $this->renderPartial( $this->data() );

		$this->assertStringContainsString( '12 lines (tail)', $html );
		$this->assertStringContainsString( 'data-gdc-chart="bar"', $html );
		$this->assertStringContainsString( 'Apache/2.4', $html );
		$this->assertStringContainsString( 'Uncaught Error: demo', $html );
		$this->assertStringContainsString( 'a.php:12', $html );
		$this->assertStringContainsString( 'Plain item', $html );
		$this->assertStringContainsString( 'Warn item', $html );
		$this->assertStringNotContainsString( 'No fatal errors recorded.', $html );
	}

	public function testSingleLogLineUsesSingularLabel(): void {
		$data                  = $this->data();
		$data['log']['lines']  = 1;
		$data['log']['partial'] = false;

		$html = $this->renderPartial( $data );

		$this->assertStringContainsString( '1 line', $html );
		$this->assertStringNotContainsString( '1 line (tail)', $html );
	}

	public function testPartialWithoutChartsShowsEmptyStates(): void {		$data                    = $this->data();
		$data['log']['lines']    = null;
		$data['log']['partial']  = false;
		$data['last_fatal']      = null;
		$data['charts']['cron']['values']     = array();
		$data['charts']['autoload']['values'] = array();
		$data['system']['server_software']    = '';

		$html = $this->renderPartial( $data );

		$this->assertStringContainsString( 'No fatal errors recorded.', $html );
		$this->assertStringContainsString( 'Nothing scheduled in the next 24 hours.', $html );
		$this->assertStringContainsString( 'No autoloaded options found.', $html );
		$this->assertStringNotContainsString( 'Apache/2.4', $html );
	}

	public function testOnboardingRendersSetupStepsAndQuickFix(): void {
		$data                       = $this->data();
		$data['options']['log_enabled'] = 0;
		$data['wp_config']['wp_debug']  = false;
		$data['wp_config']['wp_debug_log'] = false;
		$data['onboarding']         = array(
			'visible'      => true,
			'capture_done' => false,
			'test_done'    => false,
			'log_viewed'   => false,
		);

		$html = $this->renderPartial( $data );

		$this->assertStringContainsString( 'gdc-onboarding', $html );
		$this->assertStringContainsString( 'Set up error capture in three steps', $html );
		$this->assertStringContainsString( '0 / 3', $html );
		$this->assertStringContainsString( 'gdc_quick_debug', $html );
		$this->assertStringContainsString( 'gdc-generate-error', $html );
		$this->assertStringContainsString( 'Hide this guide', $html );
		$this->assertStringNotContainsString( 'gdc-debug-dependency', $html );
	}

	public function testOnboardingShowsCompletedState(): void {
		$data               = $this->data();
		$data['onboarding'] = array(
			'visible'      => true,
			'capture_done' => true,
			'test_done'    => true,
			'log_viewed'   => true,
		);

		$html = $this->renderPartial( $data );

		$this->assertStringContainsString( '3 / 3', $html );
		$this->assertStringContainsString( 'It works.', $html );
		$this->assertGreaterThanOrEqual( 3, substr_count( $html, '>Done<' ) );
		$this->assertStringContainsString( 'is-done', $html );
	}

	public function testDismissedOnboardingFallsBackToDependencyNotice(): void {
		$data                              = $this->data();
		$data['wp_config']['wp_debug']     = false;
		$data['wp_config']['wp_debug_log'] = false;
		$data['onboarding']['visible']     = false;

		$html = $this->renderPartial( $data );

		$this->assertStringNotContainsString( 'gdc-onboarding', $html );
		$this->assertStringContainsString( 'gdc-debug-dependency', $html );
	}

	public function testHeroShowsPartialStateWhenDebugIsOff(): void {
		$data                              = $this->data();
		$data['options']['log_enabled']    = 0;
		$data['wp_config']['wp_debug']     = false;
		$data['wp_config']['wp_debug_log'] = false;

		$html = $this->renderPartial( $data );

		$this->assertStringContainsString( 'GLOBUS is on, but errors are not captured', $html );
		$this->assertStringContainsString( 'data-gdc-capture="0"', $html );
		$this->assertStringContainsString( 'WP_DEBUG is off, so PHP does not report errors yet.', $html );
	}

	public function testHeroShowsPartialStateWhenLoggingIsOff(): void {
		$data                           = $this->data();
		$data['options']['log_enabled'] = 0;
		$data['wp_config']['wp_debug']  = true;
		$data['wp_config']['wp_debug_log'] = false;

		$html = $this->renderPartial( $data );

		$this->assertStringContainsString( 'GLOBUS is on, but errors are not captured', $html );
		$this->assertStringContainsString( 'Logging is off, so errors are not written to the log yet.', $html );
	}

	public function testHeroShowsOffStateWhenPluginIsDisabled(): void {
		$data                           = $this->data();
		$data['options']['enabled']     = 0;
		$data['options']['log_enabled'] = 0;
		$data['wp_config']['wp_debug_log'] = false;

		$html = $this->renderPartial( $data );

		$this->assertStringContainsString( 'WordPress is handling PHP errors', $html );
		$this->assertStringContainsString( 'data-gdc-capture="0"', $html );
		$this->assertStringContainsString( 'gdc-tx-amber', $html );
	}

	public function testPartialRendersWithoutOnboardingKey(): void {
		$data = $this->data();
		unset( $data['onboarding'] );

		$html = $this->renderPartial( $data );

		$this->assertStringNotContainsString( 'gdc-onboarding', $html );
		$this->assertStringContainsString( 'gdc-debug-dependency', $html );
	}
}

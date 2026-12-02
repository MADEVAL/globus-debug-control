<?php
/**
 * Tests for the shared admin UI helpers and screen composition.
 *
 * @package GlobusDebugControl
 */

declare(strict_types=1);

namespace GDC\Tests;

use GDC_UI;

/**
 * Admin UI helper tests.
 */
final class UiTest extends WordPressTestCase {

	/**
	 * Renders the current plugin shell and returns the HTML.
	 *
	 * @param string $tab Module id.
	 * @return string
	 */
	private function renderPage( string $tab = '' ): string {
		$_GET['page'] = 'globus-debug-control';

		if ( '' !== $tab ) {
			$_GET['tab'] = $tab;
		} else {
			unset( $_GET['tab'] );
		}

		ob_start();
		$this->plugin()->render_settings_page();
		$html = (string) ob_get_clean();

		unset( $_GET['page'], $_GET['tab'] );

		return $html;
	}

	public function testWpDebugChipIsNeutralWhenOff(): void {
		$html = GDC_UI::wp_debug_chip( false, 'https://example.test/wp-admin/admin.php?page=globus-debug-control&tab=wpcfg' );

		$this->assertStringContainsString( 'WP_DEBUG OFF', $html );
		$this->assertStringContainsString( 'gdc-chip--neutral', $html );
		$this->assertStringContainsString( 'gdc-dot--grey', $html );
		$this->assertStringContainsString( 'href="https://example.test/', $html );
		$this->assertStringNotContainsString( 'gdc-chip--red', $html, 'Off is a neutral state, not an error.' );
	}

	public function testWpDebugChipIsGreenWhenOn(): void {
		$html = GDC_UI::wp_debug_chip( true, 'https://example.test/wp-admin/admin.php?page=globus-debug-control&tab=wpcfg' );

		$this->assertStringContainsString( 'WP_DEBUG ON', $html );
		$this->assertStringContainsString( 'gdc-chip--green', $html );
		$this->assertStringNotContainsString( 'gdc-chip--red', $html, 'On is the working mode, not an error.' );
		$this->assertStringNotContainsString( 'gdc-dot--grey', $html );
	}

	public function testWpDebugChipCanRenderWithoutLink(): void {
		$html = GDC_UI::wp_debug_chip( false );

		$this->assertStringStartsWith( '<span', $html );
		$this->assertStringNotContainsString( '<a ', $html );
	}

	public function testActionCardRendersEscapedContent(): void {
		$html = GDC_UI::action_card( 'https://example.test/?a=1&b=2', 'clock', 'Cron <task>', 'Review hooks & schedules' );

		$this->assertStringContainsString( 'class="gdc-quick"', $html );
		$this->assertStringContainsString( 'Cron <task>', $html );
		$this->assertStringContainsString( 'Review hooks & schedules', $html );
		$this->assertStringContainsString( '#gdc-i-clock', $html );
		$this->assertStringContainsString( 'https://example.test/?a=1&b=2', $html );
	}

	public function testSearchIndexMovesSystemInformationToOverview(): void {
		$labels = array_column( GDC_UI::search_index(), 't' );

		$this->assertContains( 'System information', $labels );
		$this->assertContains( 'Debug readiness', $labels );

		$urls = array_column( GDC_UI::search_index(), 'u' );

		foreach ( $urls as $url ) {
			$this->assertStringNotContainsString( 'gdc-setting-system', $url );
		}
	}

	public function testOverviewShowsQuickActionsReadinessAndSystemInformation(): void {
		$html = $this->renderPage();

		$this->assertStringContainsString( 'gdc-quick-grid', $html );
		$this->assertStringNotContainsString( 'Quick actions', $html );
		$this->assertStringNotContainsString( 'Jump straight to the tool you need.', $html );
		$this->assertStringContainsString( 'Debug readiness', $html );
		$this->assertStringContainsString( 'id="gdc-systeminfo"', $html );
		$this->assertStringContainsString( 'System information', $html );
		$this->assertStringContainsString( 'GLOBUS handling', $html );
		$this->assertStringNotContainsString( 'Master switch', $html );
		$this->assertStringNotContainsString( 'Plugin active', $html );
		$this->assertStringContainsString( 'Also from GLOBUS.studio', $html );
		$this->assertStringNotContainsString( 'System health', $html );
		$this->assertMatchesRegularExpression( '/WP_DEBUG (ON|OFF)/', $html );
		$this->assertStringContainsString( 'gdc-chip--link', $html );
	}

	public function testEveryModuleRendersThroughTheSharedShell(): void {
		foreach ( array( 'settings', 'wpcfg', 'log', 'cron', 'transients', 'autoloaded', 'http', 'constants' ) as $tab ) {
			$html = $this->renderPage( $tab );

			$this->assertStringContainsString( 'data-page="' . $tab . '"', $html, 'Module did not render: ' . $tab );
			$this->assertStringContainsString( 'gdc-app', $html );
			$this->assertStringContainsString( 'gdc-snav', $html );
		}
	}

	public function testSettingsPartialShowsLogPathAndMailCircuitAlert(): void {
		$GLOBALS['gdc_test_state']['options']['gdc_fatal_mail_circuit'] = time();

		$gdc_opts         = array_merge(
			\GDC_Options_Schema::defaults(),
			array(
				'enabled'     => 1,
				'log_enabled' => 1,
				'log_path'    => '/var/www/html/wp-content/debug.log',
			)
		);
		$gdc_opt          = 'globus_debug_control_options';
		$gdc_log_path     = '/var/www/html/wp-content/debug.log';
		$gdc_log_exists   = true;
		$gdc_log_size     = 2048;
		$gdc_mu_installed = true;

		ob_start();
		include GDC_INCLUDES . '/ui/partials/settings-tab.php';
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'Alerts were disabled after three consecutive send failures', $html );
		$this->assertStringContainsString( '/var/www/html/wp-content/debug.log', $html );
		$this->assertStringNotContainsString( 'file does not exist yet', $html );
	}

	public function testModuleSlugFallsBackForUnknownModule(): void {
		$this->assertSame( 'gdc-log', GDC_UI::module_slug( 'log' ) );
		$this->assertSame( 'globus-debug-control', GDC_UI::module_slug( 'missing' ) );
	}

	public function testTeReturnsEscapedTextThroughHelper(): void {
		$this->assertSame( 'a < b', GDC_UI::te( 'a < b' ) );
	}

	public function testSwitchRowRendersValueLabelWhenProvided(): void {
		$html = GDC_UI::switch_row( 'demo[enabled]', true, 'Demo', 'Desc', array( 'value_label' => 'On value' ) );

		$this->assertStringContainsString( 'On value', $html );
		$this->assertStringContainsString( 'gdc-tx-green', $html );
	}

	public function testSettingsNoLongerShowsSystemInformation(): void {
		$html = $this->renderPage( 'settings' );

		$this->assertStringContainsString( 'Save changes', $html );
		$this->assertStringContainsString( 'GLOBUS error handling', $html );
		$this->assertStringContainsString( 'WordPress default', $html );
		$this->assertStringNotContainsString( 'Enable debug control', $html );
		$this->assertStringNotContainsString( 'gdc-setting-system', $html );
		$this->assertStringNotContainsString( 'System information', $html );
	}

	public function testCronPageHeaderContainsExportCsvAction(): void {
		$GLOBALS['gdc_test_state']['cron_array'] = array(
			time() + 3600 => array(
				'gdc_header_hook' => array(
					'hash' => array(
						'schedule' => 'hourly',
						'interval' => 3600,
						'args'     => array(),
					),
				),
			),
		);

		$html = $this->renderPage( 'cron' );

		$this->assertStringContainsString( 'cron_csv=1', $html );
		$this->assertStringContainsString( 'Export CSV', $html );
		$this->assertStringContainsString( 'Settings', $html );
	}
}

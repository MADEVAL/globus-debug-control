<?php
declare(strict_types=1);

namespace GDC\Tests;

final class FatalMailerTest extends WordPressTestCase {
	protected function setUp(): void {
		parent::setUp();

		$GLOBALS['gdc_test_state']['options']['admin_email'] = 'admin@example.test';

		$this->refreshOptions([
			'enabled'                  => 1,
			'fatal_email_enabled'      => 1,
			'fatal_email_recipient'    => 'dev@example.test',
			'fatal_email_max_per_hour' => 5,
		]);
	}

	/**
	 * @param string $message Fatal message.
	 * @return array<string, mixed>
	 */
	private function record( string $message = 'Fatal boom' ): array {
		return [
			'ts'      => gmmktime(10, 0, 0, 4, 12, 2026),
			'message' => $message,
			'file'    => '/var/www/html/wp-content/plugin.php',
			'line'    => 42,
		];
	}

	public function testIsEnabledReflectsOption(): void {
		$this->assertTrue(\GDC_Fatal_Mailer::is_enabled());

		$this->refreshOptions(['enabled' => 1, 'fatal_email_enabled' => 0]);
		$this->assertFalse(\GDC_Fatal_Mailer::is_enabled());
	}

	public function testRecipientFallsBackToAdminEmail(): void {
		$this->refreshOptions(['enabled' => 1, 'fatal_email_recipient' => '']);

		$this->assertSame('admin@example.test', \GDC_Fatal_Mailer::recipient());
	}

	public function testRecipientRejectsInvalidAddress(): void {
		$this->refreshOptions(['enabled' => 1, 'fatal_email_recipient' => 'not-an-email']);
		$GLOBALS['gdc_test_state']['options']['admin_email'] = 'also-not-an-email';

		$this->assertSame('', \GDC_Fatal_Mailer::recipient());
	}

	public function testSendBuildsAndSendsAlert(): void {
		$this->assertTrue(\GDC_Fatal_Mailer::send($this->record()));

		$mails = $GLOBALS['gdc_test_state']['mails'];
		$this->assertCount(1, $mails);
		$this->assertSame('dev@example.test', $mails[0]['to']);
		$this->assertStringContainsString('Fatal error: Fatal boom', $mails[0]['subject']);
		$this->assertStringContainsString('/var/www/html/wp-content/plugin.php:42', $mails[0]['message']);
		$this->assertStringContainsString('tab=log', $mails[0]['message']);
	}

	public function testSendSkipsWhenAlertsAreDisabled(): void {
		$this->refreshOptions(['enabled' => 1, 'fatal_email_enabled' => 0]);

		$this->assertFalse(\GDC_Fatal_Mailer::send($this->record()));
		$this->assertCount(0, $GLOBALS['gdc_test_state']['mails']);
	}

	public function testSendDeduplicatesTheSameFatal(): void {
		$record = $this->record();

		$this->assertTrue(\GDC_Fatal_Mailer::send($record));
		$this->assertFalse(\GDC_Fatal_Mailer::send($record));
		$this->assertCount(1, $GLOBALS['gdc_test_state']['mails']);
	}

	public function testSendStopsAtHourlyLimit(): void {
		$this->refreshOptions([
			'enabled'                  => 1,
			'fatal_email_enabled'      => 1,
			'fatal_email_max_per_hour' => 1,
		]);

		$this->assertTrue(\GDC_Fatal_Mailer::send($this->record('First')));
		$this->assertFalse(\GDC_Fatal_Mailer::send($this->record('Second')));
		$this->assertCount(1, $GLOBALS['gdc_test_state']['mails']);
	}

	public function testTestEmailBypassesEnabledSwitchAndDedupe(): void {
		$this->refreshOptions(['enabled' => 1, 'fatal_email_enabled' => 0]);

		$this->assertTrue(\GDC_Fatal_Mailer::send($this->record(), true));
		$this->assertTrue(\GDC_Fatal_Mailer::send($this->record(), true));
		$this->assertCount(2, $GLOBALS['gdc_test_state']['mails']);
	}

	public function testThreeFailuresDisableAlerts(): void {
		$GLOBALS['gdc_test_state']['mail_result'] = false;

		$this->assertFalse(\GDC_Fatal_Mailer::send($this->record('Fail one')));
		$this->assertFalse(\GDC_Fatal_Mailer::send($this->record('Fail two')));
		$this->assertFalse(\GDC_Fatal_Mailer::send($this->record('Fail three')));

		$this->assertSame(3, (int) ($GLOBALS['gdc_test_state']['options']['gdc_fatal_mail_failures'] ?? 0));
		$this->assertArrayHasKey('gdc_fatal_mail_circuit', $GLOBALS['gdc_test_state']['options']);
		$this->assertFalse(\GDC_Fatal_Mailer::is_enabled());
	}

	public function testSuccessfulSendResetsFailureCounter(): void {
		$GLOBALS['gdc_test_state']['mail_result'] = false;
		\GDC_Fatal_Mailer::send($this->record('Failure'));

		$GLOBALS['gdc_test_state']['mail_result'] = true;
		\GDC_Fatal_Mailer::send($this->record('Success'));

		$this->assertArrayNotHasKey('gdc_fatal_mail_failures', $GLOBALS['gdc_test_state']['options']);
	}

	public function testCaptureFatalErrorSendsAnEmail(): void {
		$this->plugin()->capture_fatal_error([
			'type'    => E_ERROR,
			'message' => 'Captured fatal',
			'file'    => '/a.php',
			'line'    => 5,
		]);

		$this->assertCount(1, $GLOBALS['gdc_test_state']['mails']);
	}

	public function testAjaxSendTestReturnsSuccess(): void {
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Fatal_Mailer::ajax_send_test();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];

		$this->assertTrue($response['success']);
		$this->assertSame('dev@example.test', $response['data']['recipient']);
		$this->assertCount(1, $GLOBALS['gdc_test_state']['mails']);
	}

	public function testAjaxSendTestReportsMailFailure(): void {
		$GLOBALS['gdc_test_state']['mail_result'] = false;
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Fatal_Mailer::ajax_send_test();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$response = $GLOBALS['gdc_test_state']['json_response'];

		$this->assertFalse($response['success']);
		$this->assertStringContainsString('wp_mail() rejected', $response['data']['message']);
	}

	public function testAjaxSendTestRequiresCapability(): void {
		$GLOBALS['gdc_test_state']['current_user_can'] = false;
		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Fatal_Mailer::ajax_send_test();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$this->assertFalse($GLOBALS['gdc_test_state']['json_response']['success']);
		$this->assertCount(0, $GLOBALS['gdc_test_state']['mails']);
	}

	public function testAjaxSendTestRejectsMissingRecipient(): void {
		$this->refreshOptions(['enabled' => 1, 'fatal_email_recipient' => '']);
		$GLOBALS['gdc_test_state']['options']['admin_email'] = '';

		$_POST['_ajax_nonce'] = 'test_nonce';

		try {
			\GDC_Fatal_Mailer::ajax_send_test();
		} catch (\GDC_Test_WpDieException $e) {
		}

		$this->assertFalse($GLOBALS['gdc_test_state']['json_response']['success']);
	}
}

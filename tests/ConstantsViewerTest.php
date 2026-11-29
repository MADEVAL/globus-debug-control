<?php
declare(strict_types=1);

namespace GDC\Tests;

final class ConstantsViewerTest extends WordPressTestCase {

	// -------------------------------------------------------------------------
	// sensitive_keys()
	// -------------------------------------------------------------------------

	public function testSensitiveKeysContainsDbPassword(): void {
		$this->assertContains('DB_PASSWORD', \GDC_Constants_Viewer::sensitive_keys());
	}

	public function testSensitiveKeysContainsAuthSalts(): void {
		$sensitive = \GDC_Constants_Viewer::sensitive_keys();
		$expected  = ['AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY',
		              'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT'];

		foreach ($expected as $key) {
			$this->assertContains($key, $sensitive, "Expected '$key' in sensitive_keys()");
		}
	}

	// -------------------------------------------------------------------------
	// format_value()
	// -------------------------------------------------------------------------

	public function testFormatValueMasksSensitiveKey(): void {
		$result = \GDC_Constants_Viewer::format_value('DB_PASSWORD', 'secret123', ['DB_PASSWORD']);

		$this->assertSame('*** (masked)', $result);
	}

	public function testFormatValueBoolTrue(): void {
		$result = \GDC_Constants_Viewer::format_value('WP_DEBUG', true, []);

		$this->assertSame('true', $result);
	}

	public function testFormatValueBoolFalse(): void {
		$result = \GDC_Constants_Viewer::format_value('WP_DEBUG', false, []);

		$this->assertSame('false', $result);
	}

	public function testFormatValueNull(): void {
		$result = \GDC_Constants_Viewer::format_value('SOME_CONST', null, []);

		$this->assertSame('null', $result);
	}

	public function testFormatValueString(): void {
		$result = \GDC_Constants_Viewer::format_value('ABSPATH', '/var/www/html/', []);

		$this->assertSame('/var/www/html/', $result);
	}

	public function testFormatValueInteger(): void {
		$result = \GDC_Constants_Viewer::format_value('WP_MEMORY_LIMIT', 256, []);

		$this->assertSame('256', $result);
	}

	public function testFormatValueArray(): void {
		$result = \GDC_Constants_Viewer::format_value('SOME_CONST', ['a', 'b', 'c'], []);

		$this->assertSame('array(3)', $result);
	}

	public function testFormatValueObject(): void {
		$result = \GDC_Constants_Viewer::format_value('SOME_CONST', new \stdClass(), []);

		$this->assertSame('object(stdClass)', $result);
	}

	// -------------------------------------------------------------------------
	// get_wp_constants()
	// -------------------------------------------------------------------------

	public function testGetWpConstantsReturnsOnlyNonEmptyGroups(): void {
		$groups = \GDC_Constants_Viewer::get_wp_constants();

		foreach ($groups as $label => $constants) {
			$this->assertNotEmpty($constants, "Group '$label' should not be empty after array_filter");
		}
	}

	public function testGetWpConstantsGroupsAreArrays(): void {
		$groups = \GDC_Constants_Viewer::get_wp_constants();

		foreach ($groups as $constants) {
			$this->assertIsArray($constants);
		}
	}

	public function testGetWpConstantsIncludesDebugGroup(): void {
		// WP_DEBUG is defined in bootstrap.php as true.
		$groups = \GDC_Constants_Viewer::get_wp_constants();

		$this->assertArrayHasKey('debug', $groups);
		$this->assertArrayHasKey('WP_DEBUG', $groups['debug']);
	}

	public function testGetWpConstantsIncludesAbspathInPathsGroup(): void {
		$groups = \GDC_Constants_Viewer::get_wp_constants();

		$this->assertArrayHasKey('paths', $groups);
		$this->assertArrayHasKey('ABSPATH', $groups['paths']);
	}

	public function testGetWpConstantsMasksDbPassword(): void {
		// DB_PASSWORD is defined in bootstrap as 'test_password'.
		$groups = \GDC_Constants_Viewer::get_wp_constants();

		if (isset($groups['database']['DB_PASSWORD'])) {
			$this->assertSame('*** (masked)', $groups['database']['DB_PASSWORD']);
		} else {
			// DB_PASSWORD not defined — acceptable.
			$this->assertTrue(true);
		}
	}

	public function testGetWpConstantsMasksAuthKey(): void {
		// AUTH_KEY is defined in bootstrap.
		$groups = \GDC_Constants_Viewer::get_wp_constants();

		if (isset($groups['auth']['AUTH_KEY'])) {
			$this->assertSame('*** (masked)', $groups['auth']['AUTH_KEY']);
		} else {
			$this->assertTrue(true);
		}
	}

	public function testGetWpConstantsIncludesPluginAndThemeConstants(): void {
		if (! defined('GDC_TEST_PLUGIN_CONSTANT')) {
			define('GDC_TEST_PLUGIN_CONSTANT', 'plugin-value');
		}

		$groups = \GDC_Constants_Viewer::get_wp_constants();

		$this->assertArrayHasKey('plugin-theme', $groups);
		$this->assertSame('plugin-value', $groups['plugin-theme']['GDC_TEST_PLUGIN_CONSTANT']);
	}

	public function testGetWpConstantsSortsEachGroup(): void {
		$groups = \GDC_Constants_Viewer::get_wp_constants();

		foreach ($groups as $constants) {
			$names = array_keys($constants);
			$sorted = $names;
			sort($sorted, SORT_NATURAL | SORT_FLAG_CASE);
			$this->assertSame($sorted, $names);
		}
	}

	public function testFormatValueMasksHeuristicSecretNames(): void {
		$this->assertSame('*** (masked)', \GDC_Constants_Viewer::format_value('STRIPE_SECRET_KEY', 'sk_live_x', []));
		$this->assertSame('*** (masked)', \GDC_Constants_Viewer::format_value('MY_API_KEY', 'abc', []));
		$this->assertSame('*** (masked)', \GDC_Constants_Viewer::format_value('SMTP_PASSWORD', 'pw', []));
		$this->assertSame('visible', \GDC_Constants_Viewer::format_value('SITE_NAME', 'visible', []));
	}

	// -------------------------------------------------------------------------
	// render()
	// -------------------------------------------------------------------------

	public function testRenderOutputsGroupHeadings(): void {
		ob_start();
		\GDC_Constants_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-constant-group-heading', $html);
	}

	public function testRenderOutputsConstantsTable(): void {
		ob_start();
		\GDC_Constants_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('gdc-constants-table', $html);
	}

	public function testRenderShowsBackLinkToWpcfgTab(): void {
		ob_start();
		\GDC_Constants_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('page=globus-debug-control', $html);
		$this->assertStringContainsString('tab=wpcfg', $html);
	}

	public function testRenderMaskedValuesUseMaskedClass(): void {
		ob_start();
		\GDC_Constants_Viewer::render();
		$html = ob_get_clean();

		// If any sensitive constant is defined, masked class should appear.
		$groups = \GDC_Constants_Viewer::get_wp_constants();
		$has_sensitive = false;
		foreach ($groups as $constants) {
			if (in_array('*** (masked)', array_values($constants), true)) {
				$has_sensitive = true;
				break;
			}
		}

		if ($has_sensitive) {
			$this->assertStringContainsString('gdc-constant-masked', $html);
		} else {
			$this->assertStringNotContainsString('*** (masked)', $html);
		}
	}

	public function testRenderWpDebugValueIsDisplayed(): void {
		ob_start();
		\GDC_Constants_Viewer::render();
		$html = ob_get_clean();

		$this->assertStringContainsString('WP_DEBUG', $html);
	}

	public function testGroupLabelsAreSeparateFromStableSlugs(): void {
		$this->assertSame('Debug', \GDC_Constants_Viewer::group_label('debug'));
		$this->assertSame('Plugin & Theme', \GDC_Constants_Viewer::group_label('plugin-theme'));
		$this->assertSame('unknown-slug', \GDC_Constants_Viewer::group_label('unknown-slug'));
	}
}

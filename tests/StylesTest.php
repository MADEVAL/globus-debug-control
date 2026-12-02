<?php
/**
 * Guards the shared control-size contract in the design tokens and CSS.
 *
 * @package GlobusDebugControl
 */

declare(strict_types=1);

namespace GDC\Tests;

use PHPUnit\Framework\TestCase;

/**
 * CSS token tests.
 */
final class StylesTest extends TestCase {

	/**
	 * Returns a stylesheet body.
	 *
	 * @param string $file File name inside assets/css.
	 * @return string
	 */
	private function css( string $file ): string {
		$path = dirname( __DIR__ ) . '/globus-debug-control/assets/css/' . $file;

		$this->assertFileExists( $path );

		return (string) file_get_contents( $path );
	}

	public function testControlHeightTokensExist(): void {
		$css = $this->css( 'gdc-tokens.css' );

		$this->assertStringContainsString( '--gdc-control-h: 34px;', $css );
		$this->assertStringContainsString( '--gdc-control-h-sm: 28px;', $css );
	}

	public function testButtonsAndInputsShareTheControlHeight(): void {
		$css = $this->css( 'gdc-ui.css' );

		$this->assertMatchesRegularExpression( '/\.gdc-btn\s*\{[^}]*height:\s*var\(--gdc-control-h\)/s', $css );
		$this->assertMatchesRegularExpression( '/\.gdc-input\s*\{[^}]*height:\s*var\(--gdc-control-h\)/s', $css );
		$this->assertMatchesRegularExpression( '/select\.gdc-input\s*\{[^}]*height:\s*var\(--gdc-control-h\)/s', $css );
		$this->assertMatchesRegularExpression( '/\.gdc-btn--icon\s*\{[^}]*width:\s*var\(--gdc-control-h\)/s', $css );
	}

	public function testToolbarFiltersUseTheControlHeight(): void {
		$css = $this->css( 'gdc-components.css' );

		$this->assertMatchesRegularExpression( '/\.gdc-filterbar-check\s*\{[^}]*height:\s*var\(--gdc-control-h\)/s', $css );
	}

	public function testQuickActionsAndSystemInfoHaveLayoutRules(): void {
		$css = $this->css( 'gdc-ui.css' );

		foreach ( array( '.gdc-quick-grid', '.gdc-quick', '.gdc-sysinfo' ) as $selector ) {
			$this->assertStringContainsString( $selector, $css );
		}
	}
}

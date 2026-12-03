/**
 * End-to-end smoke test for the GLOBUS Debug Control admin screens.
 *
 * Dev-only. Uses the Playwright copy that ships with tools/screenshots, so no
 * extra npm install is needed. Requires a running local WordPress with the
 * plugin active and an administrator account.
 *
 * Usage:
 *   $env:GDC_E2E_USER='admin'; $env:GDC_E2E_PASS='...'; node tests/e2e/admin-smoke.mjs
 *
 * Environment:
 *   GDC_E2E_URL   Base URL (default http://127.0.0.1:8088)
 *   GDC_E2E_USER  Administrator login (required)
 *   GDC_E2E_PASS  Administrator password (required)
 */

import { chromium } from '../../tools/screenshots/node_modules/playwright/index.mjs';

const BASE = process.env.GDC_E2E_URL || 'http://127.0.0.1:8088';
const USER = process.env.GDC_E2E_USER;
const PASS = process.env.GDC_E2E_PASS;

if ( ! USER || ! PASS ) {
	console.log( 'SKIP: set GDC_E2E_USER and GDC_E2E_PASS to run the admin smoke test.' );
	process.exit( 0 );
}

const PAGES = [
	[ 'overview', 'Overview' ],
	[ 'settings', 'Settings' ],
	[ 'wpcfg', 'WP_DEBUG' ],
	[ 'log', 'Error Log' ],
	[ 'cron', 'Cron Tasks' ],
	[ 'transients', 'Transients' ],
	[ 'autoloaded', 'Autoloaded Options' ],
	[ 'http', 'HTTP Log' ],
	[ 'constants', 'Constants' ],
];

const failures = [];
const pageErrors = [];

function check( name, condition, detail = '' ) {
	if ( condition ) {
		console.log( `  ok   ${ name }` );
		return;
	}

	failures.push( `${ name }${ detail ? ' - ' + detail : '' }` );
	console.log( `  FAIL ${ name }${ detail ? ' - ' + detail : '' }` );
}

async function gotoPage( page, tab ) {
	const url = 'overview' === tab
		? `${ BASE }/wp-admin/admin.php?page=globus-debug-control`
		: `${ BASE }/wp-admin/admin.php?page=globus-debug-control&tab=${ tab }`;
	const response = await page.goto( url, {
		waitUntil: 'domcontentloaded',
	} );
	await page.waitForTimeout( 500 );
	return response;
}

const browser = await chromium.launch();
const context = await browser.newContext( { viewport: { width: 1500, height: 1000 } } );
const page = await context.newPage();

page.on( 'pageerror', ( error ) => pageErrors.push( error.message ) );

try {
	await page.goto( `${ BASE }/wp-login.php`, { waitUntil: 'domcontentloaded' } );

	if ( await page.locator( '#user_login' ).count() ) {
		await page.fill( '#user_login', USER );
		await page.fill( '#user_pass', PASS );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
			page.click( '#wp-submit' ),
		] );
	}

	console.log( '\nAdmin menu' );

	const menuItem = page.locator( '#adminmenu li.toplevel_page_globus-debug-control' );
	check( 'single plugin menu item', ( await menuItem.count() ) === 1 );
	check( 'no plugin submenu items', ( await page.locator( '#adminmenu .toplevel_page_globus-debug-control .wp-submenu li' ).count() ) === 0 );
	check(
		'no menu icon image',
		( await page.locator( '#adminmenu .toplevel_page_globus-debug-control .wp-menu-image img' ).count() ) === 0
	);

	const menuBox = await menuItem.boundingBox();
	check( 'menu item height <= 40px', !! menuBox && menuBox.height <= 40, menuBox ? `${ Math.round( menuBox.height ) }px` : 'missing' );

	const adminBarNode = page.locator( '#wp-admin-bar-gdc-debug' );
	check( 'admin bar node renders', ( await adminBarNode.count() ) === 1 );
	check( 'admin bar has three actions', ( await adminBarNode.locator( '#wp-admin-bar-gdc-debug-default li a.ab-item' ).count() ) === 3 );
	check(
		'admin bar shows debug status',
		( ( await page.locator( '#wp-admin-bar-gdc-debug-status' ).textContent() ) || '' ).includes( 'WP_DEBUG' )
	);

	console.log( '\nScreens' );

	for ( const [ slug, heading ] of PAGES ) {
		const response = await gotoPage( page, slug );
		const h1 = ( await page.locator( '.gdc-pagehead-title' ).first().textContent().catch( () => '' ) || '' ).trim();
		const bodyText = await page.locator( 'body' ).innerText().catch( () => '' );

		check( `${ slug } loads`, response && response.status() === 200 );
		check( `${ slug } renders the shell`, ( await page.locator( '.gdc-app' ).count() ) === 1 );
		const maxHeight = await page.locator( '.gdc-app' ).evaluate( ( el ) => getComputedStyle( el ).maxHeight );
		check( `${ slug } shell is not viewport-locked`, maxHeight === 'none' || maxHeight === '', maxHeight );
		check( `${ slug } heading`, h1 === heading, h1 );
		check( `${ slug } nav highlight`, ( await page.locator( '.gdc-snav-item.is-active' ).count() ) === 1 );
		check(
			`${ slug } has no PHP error output`,
			! /(?:Fatal error|Parse error|Warning|Notice|Deprecated):[\s\S]{0,200}?\bon line \d+/.test( bodyText )
		);
	}

	console.log( '\nAutoload totals' );

	await gotoPage( page, 'autoloaded' );
	const autoloadLabels = ( await page.locator( '.gdc-options-viewer .gdc-kpi-label' ).allTextContents() ).map( ( label ) => label.trim() );
	const autoloadValues = ( await page.locator( '.gdc-options-viewer .gdc-kpi-n' ).allTextContents() ).map( ( value ) => value.trim() );

	check( 'row count card explains the full table', autoloadLabels.includes( 'Autoloaded rows' ), autoloadLabels.join( ', ' ) );
	check( 'size card explains the full table', autoloadLabels.includes( 'Total size' ), autoloadLabels.join( ', ' ) );
	check(
		'autoload row count is a positive number',
		autoloadValues.length >= 1 && /^[\d,. ]+$/.test( autoloadValues[ 0 ] ) && parseInt( autoloadValues[ 0 ].replace( /[^\d]/g, '' ), 10 ) > 0,
		autoloadValues[ 0 ]
	);
	check(
		'autoload size is rendered',
		autoloadValues.length >= 2 && autoloadValues[ 1 ].length > 0,
		autoloadValues[ 1 ]
	);

	console.log( '\nCommand palette' );

	await gotoPage( page, 'overview' );
	await page.keyboard.press( 'Control+k' );
	await page.waitForTimeout( 200 );
	check( 'Ctrl+K opens', ( await page.locator( '#gdc-palette:not([hidden])' ).count() ) === 1 );
	check( 'input is focused', await page.evaluate( () => document.activeElement && document.activeElement.id === 'gdc-pal-input' ) );

	await page.keyboard.press( 'Tab' );
	await page.keyboard.press( 'Tab' );
	check(
		'Tab stays inside the dialog',
		await page.evaluate( () => document.querySelector( '#gdc-palette' ).contains( document.activeElement ) )
	);

	await page.keyboard.press( 'Escape' );
	await page.waitForTimeout( 150 );
	check( 'Escape closes', ( await page.locator( '#gdc-palette[hidden]' ).count() ) === 1 );

	console.log( '\nWP config backups' );

	await gotoPage( page, 'wpcfg' );
	const backupCard = page.locator( '#gdc-wpconfig-backups' );
	const backupRows = backupCard.locator( '.gdc-togglerow' );
	check( 'backup card renders', ( await backupCard.count() ) === 1 );
	check(
		'security toggles render',
		( await page.locator( '#gdc-wpcfg-wp_disable_fatal_error_handler, #gdc-wpcfg-disallow_file_edit, #gdc-wpcfg-disallow_file_mods' ).count() ) === 3
	);
	check(
		'every backup has a restore button',
		( await backupRows.count() ) === ( await backupCard.locator( 'button[type="submit"]' ).count() ),
		`${ await backupRows.count() } rows`
	);

	console.log( '\nConstants filter' );

	await gotoPage( page, 'constants' );
	const allRows = await page.locator( '.gdc-constant-row:visible' ).count();
	await page.fill( '#gdc-constants-filter', 'WP_DEBUG' );
	await page.waitForTimeout( 250 );
	const filteredRows = await page.locator( '.gdc-constant-row:visible' ).count();
	check( 'filter reduces rows', allRows > filteredRows && filteredRows > 0, `${ allRows } -> ${ filteredRows }` );

	console.log( '\nLog filters' );

	await gotoPage( page, 'log' );
	check( 'search control renders', ( await page.locator( '#gdc-log-search' ).count() ) === 1 );
	check( 'severity control renders', ( await page.locator( '#gdc-log-severity' ).count() ) === 1 );
	check( 'date range renders', ( await page.locator( '#gdc-log-from' ).count() ) === 1 && ( await page.locator( '#gdc-log-to' ).count() ) === 1 );

	await page.fill( '#gdc-log-search', 'GDC_FILTER_PROBE' );
	await page.selectOption( '#gdc-log-severity', 'warning' );
	await Promise.all( [
		page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
		page.click( '.gdc-log-filters button[type="submit"]' ),
	] );
	await page.waitForTimeout( 400 );

	check( 'query persists in the URL', page.url().includes( 'logq=GDC_FILTER_PROBE' ), page.url() );
	check( 'query persists in the input', ( await page.inputValue( '#gdc-log-search' ) ) === 'GDC_FILTER_PROBE' );
	check( 'severity persists in the select', ( await page.inputValue( '#gdc-log-severity' ) ) === 'warning' );
	check(
		'filtered view renders',
		( await page.locator( '.gdc-log-empty-state, #gdc-log-code' ).count() ) >= 1
	);
	check(
		'match counter reflects the filter',
		( await page.locator( '[data-gdc-log-match]' ).count() ) === 1
	);

	const resetLink = page.locator( '.gdc-log-filters a.gdc-btn--ghost' );
	check( 'reset link appears', ( await resetLink.count() ) === 1 );
	await Promise.all( [
		page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
		resetLink.click(),
	] );
	check( 'reset clears the query', ! page.url().includes( 'logq=' ) );
	check( 'reset clears the input', ( await page.inputValue( '#gdc-log-search' ) ) === '' );

	const logTotal = await page.locator( '[data-gdc-log-total]' ).first().getAttribute( 'data-gdc-log-total' ).catch( () => null );

	if ( logTotal && logTotal !== '0' ) {
		check( 'log CSV export link renders', ( await page.locator( 'a[href*="log_csv=1"]' ).count() ) === 1 );
	} else {
		console.log( '  skip log CSV export - log is empty' );
	}

	console.log( '\nLog context panel' );

	const locationMarks = page.locator( '.gdc-log-loc' );

	if ( ( await locationMarks.count() ) > 0 ) {
		await locationMarks.first().click();
		await page.waitForTimeout( 900 );

		check( 'context modal opens', ( await page.locator( '#gdc-context-modal:not([hidden])' ).count() ) === 1 );
		check( 'context rows render', ( await page.locator( '.gdc-context-line' ).count() ) > 0 );
		check( 'current line is marked', ( await page.locator( '.gdc-context-line.is-current' ).count() ) === 1 );
		check( 'context path is shown', ( ( await page.locator( '#gdc-context-path' ).textContent() ) || '' ).includes( ':' ) );

		await page.keyboard.press( 'Escape' );
		await page.waitForTimeout( 250 );
		check( 'Escape closes the context modal', ( await page.locator( '#gdc-context-modal[hidden]' ).count() ) === 1 );
	} else {
		console.log( '  skip context panel - log has no file:line locations' );
	}

	console.log( '\nLog grouping' );

	check( 'grouping toggle renders', ( await page.locator( '#gdc-log-group' ).count() ) === 1 );
	await page.check( '#gdc-log-group' );
	await Promise.all( [
		page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
		page.click( '.gdc-log-filters button[type="submit"]' ),
	] );
	await page.waitForTimeout( 500 );

	const groupedFlag  = await page.locator( '[data-gdc-log-grouped]' ).first().getAttribute( 'data-gdc-log-grouped' );
	const groupedLines = parseInt( await page.locator( '[data-gdc-log-lines]' ).first().getAttribute( 'data-gdc-log-lines' ), 10 );
	const groupedItems = parseInt( await page.locator( '[data-gdc-log-match]' ).first().getAttribute( 'data-gdc-log-match' ), 10 );

	check( 'grouping persists in the URL', page.url().includes( 'loggroup=1' ) );
	check( 'grouping flag is set', groupedFlag === '1' );
	check( 'grouped view is not larger than raw lines', groupedItems <= groupedLines, `${ groupedItems } groups / ${ groupedLines } lines` );

	if ( groupedLines > 0 ) {
		check( 'group badges render', ( await page.locator( '.gdc-group-badge' ).count() ) > 0 );
	} else {
		console.log( '  skip group badges - log is empty' );
	}

	await Promise.all( [
		page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
		page.locator( '.gdc-log-filters a.gdc-btn--ghost' ).click(),
	] );
	check( 'reset clears grouping', ! page.url().includes( 'loggroup=' ) );

	console.log( '\nHTTP filters' );

	await gotoPage( page, 'http' );
	check( 'HTTP search renders', ( await page.locator( '#gdc-http-search' ).count() ) === 1 );
	check( 'HTTP status renders', ( await page.locator( '#gdc-http-status' ).count() ) === 1 );
	check(
		'HTTP date range renders',
		( await page.locator( '#gdc-http-from' ).count() ) === 1 && ( await page.locator( '#gdc-http-to' ).count() ) === 1
	);

	await page.fill( '#gdc-http-search', 'example.test' );
	await page.selectOption( '#gdc-http-status', '5xx' );
	await Promise.all( [
		page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
		page.click( '.gdc-http-filters button[type="submit"]' ),
	] );
	check( 'HTTP filter persists in the URL', page.url().includes( 'httpq=example.test' ) && page.url().includes( 'httpstatus=5xx' ) );
	check( 'HTTP filter input persists', ( await page.inputValue( '#gdc-http-search' ) ) === 'example.test' );

	if ( await page.locator( '.gdc-http-filters a.gdc-btn--ghost' ).count() ) {
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
			page.locator( '.gdc-http-filters a.gdc-btn--ghost' ).click(),
		] );
		check( 'HTTP reset clears filters', ! page.url().includes( 'httpq=' ) );
	}

	console.log( '\nCron CSV export' );

	await gotoPage( page, 'cron' );
	const cronCsv = page.locator( 'a[href*="cron_csv=1"]' );

	if ( ( await cronCsv.count() ) > 0 ) {
		check( 'cron CSV export renders', ( await cronCsv.count() ) === 1 );
	} else {
		console.log( '  skip cron CSV export - no scheduled events' );
	}

	console.log( '\nCron run log' );

	await gotoPage( page, 'cron' );
	const cronLogToggle = page.locator( '#gdc-cron-log-toggle' );

	check( 'run log toggle renders', ( await cronLogToggle.count() ) === 1 );

	const wasRecording = ( await cronLogToggle.getAttribute( 'data-capturing' ) ) === '1';

	if ( ! wasRecording ) {
		await cronLogToggle.click();
		await page.waitForTimeout( 1800 );
		await gotoPage( page, 'cron' );
	}

	check( 'run log reports recording', ( await page.locator( '#gdc-cron-log-toggle[data-capturing="1"]' ).count() ) === 1 );

	if ( ( await page.locator( '.gdc-cron-run' ).count() ) > 0 ) {
		await page.locator( '.gdc-cron-run' ).first().click();
		await page.waitForTimeout( 1500 );
		await gotoPage( page, 'cron' );

		check( 'run log row appears', ( await page.locator( '.gdc-runs-table tbody tr' ).count() ) >= 1 );
		check( 'run log clear control renders', ( await page.locator( '#gdc-cron-log-clear' ).count() ) === 1 );
	} else {
		console.log( '  skip run log row - no scheduled events to trigger' );
	}

	if ( ( await page.locator( '#gdc-cron-log-clear' ).count() ) > 0 ) {
		await page.locator( '#gdc-cron-log-clear' ).click();
		await page.waitForTimeout( 250 );
		check( 'run log clear asks for confirmation', ( await page.locator( '#gdc-runtime-confirm' ).count() ) === 1 );

		await page.locator( '#gdc-runtime-confirm [data-gdc-ok]' ).click();
		await page.waitForTimeout( 1800 );
		await gotoPage( page, 'cron' );

		check( 'run log cleared', ( await page.locator( '.gdc-runs-table' ).count() ) === 0 );
	}

	if ( ! wasRecording ) {
		await page.locator( '#gdc-cron-log-toggle' ).click();
		await page.waitForTimeout( 1800 );
		await gotoPage( page, 'cron' );

		check( 'run log stopped', ( await page.locator( '#gdc-cron-log-toggle[data-capturing="0"]' ).count() ) === 1 );
	}

	console.log( '\nPlugin switch' );

	await gotoPage( page, 'overview' );
	const toggle = page.locator( '[data-gdc-ajax-toggle]' ).first();
	const before = await toggle.getAttribute( 'aria-checked' );
	await toggle.click();
	await page.waitForTimeout( 1200 );
	const after = await toggle.getAttribute( 'aria-checked' );
	check( 'AJAX toggle flips state', before !== after, `${ before } -> ${ after }` );
	check( 'hero title follows', ( await page.locator( '[data-gdc-state-title]' ).textContent() || '' ).trim().length > 0 );

	if ( before !== after ) {
		await toggle.click();
		await page.waitForTimeout( 1200 );
	}
	check( 'state restored', ( await toggle.getAttribute( 'aria-checked' ) ) === before );

	console.log( '\nLog refresh setting' );

	await gotoPage( page, 'settings' );
	const refreshSelect = page.locator( '#gdc-opt-log-refresh' );
	check( 'refresh select renders', ( await refreshSelect.count() ) === 1 );
	check(
		'refresh select offers every interval',
		( await refreshSelect.locator( 'option' ).evaluateAll( ( options ) => options.map( ( option ) => option.value ).join( ',' ) ) ) === '0,3,5,10'
	);

	console.log( '\nSettings portability' );

	check( 'portability card renders', ( await page.locator( '#gdc-setting-portability' ).count() ) === 1 );
	check(
		'JSON export link renders',
		( await page.locator( '#gdc-setting-portability a[href*="gdc_export_settings=1"]' ).count() ) === 1
	);
	check( 'JSON import input renders', ( await page.locator( '#gdc-setting-portability input[type="file"]' ).count() ) === 1 );
	check(
		'fatal email controls render',
		( await page.locator( '#gdc-opt-fatal-email, #gdc-opt-fatal-recipient, #gdc-opt-fatal-max, #gdc-fatal-mail-test' ).count() ) === 4
	);

	console.log( '\nSettings save' );

	await gotoPage( page, 'settings' );
	const warnings = page.locator( '#gdc-opt-warnings' );
	const warningsBefore = await warnings.isChecked();
	await warnings.setChecked( ! warningsBefore, { force: true } );

	await Promise.all( [
		page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
		page.locator( '.gdc-settings-actions button[type="submit"]' ).click(),
	] );
	await page.waitForTimeout( 400 );
	check( 'success toast appears', ( await page.locator( '.toast-success' ).count() ) >= 1 );
	check( 'value persisted', ( await page.locator( '#gdc-opt-warnings' ).isChecked() ) === ! warningsBefore );

	await page.locator( '#gdc-opt-warnings' ).setChecked( warningsBefore, { force: true } );
	await Promise.all( [
		page.waitForNavigation( { waitUntil: 'domcontentloaded' } ),
		page.locator( '.gdc-settings-actions button[type="submit"]' ).click(),
	] );
	await page.waitForTimeout( 300 );

	console.log( '\nDashboard widget' );

	const dashboard = await page.goto( `${ BASE }/wp-admin/index.php`, { waitUntil: 'domcontentloaded' } );
	await page.waitForTimeout( 500 );
	check( 'dashboard loads', dashboard && dashboard.status() === 200 );
	check( 'widget rendered', ( await page.locator( '.gdc-widget' ).count() ) >= 1 );

	console.log( '\nSite Health' );

	await page.goto( `${ BASE }/wp-admin/site-health.php`, { waitUntil: 'domcontentloaded' } );
	const siteHealthRendered = await page
		.waitForFunction( () => document.body.textContent.includes( 'The debug log is writable' ), null, { timeout: 12000 } )
		.then( () => true )
		.catch( () => false );
	check( 'Site Health shows the plugin tests', siteHealthRendered );

	console.log( '\nRuntime errors' );
	check( 'no page errors', pageErrors.length === 0, pageErrors.join( '; ' ) );
} finally {
	await browser.close();
}

if ( failures.length ) {
	console.error( `\n${ failures.length } check(s) failed:` );
	failures.forEach( ( failure ) => console.error( ` - ${ failure }` ) );
	process.exit( 1 );
}

console.log( '\nAll checks passed.' );

#!/usr/bin/env node
/**
 * Runs WordPress Plugin Check against the local sandbox plugin copy.
 *
 * The Plugin Check plugin is updated to the newest version first, so a stale
 * local copy cannot hide new findings. Both the normal and the "update"
 * (submission) checks must pass.
 *
 * Usage:
 *   node tools/plugin-check.mjs
 *
 * Environment:
 *   WP_PATH                  Sandbox directory (default: wordpress)
 *   WP_CLI                   WP-CLI phar path (default: wp-cli.phar)
 *   GDC_SKIP_PLUGIN_CHECK_UPDATE=1  Do not update Plugin Check itself
 */

import { spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );
const sandbox = resolve( root, process.env.WP_PATH || 'wordpress' );
const wpCli = resolve( root, process.env.WP_CLI || 'wp-cli.phar' );

if ( ! existsSync( resolve( sandbox, 'wp-load.php' ) ) ) {
	console.error( `Sandbox not found at ${ sandbox }. Set WP_PATH to the WordPress directory.` );
	process.exit( 1 );
}

function wp( args, extra = {} ) {
	return spawnSync( 'php', [ wpCli, `--path=${ sandbox }`, ...args ], {
		cwd: root,
		stdio: 'inherit',
		...extra,
	} );
}

function wpJson( args ) {
	const result = spawnSync( 'php', [ wpCli, `--path=${ sandbox }`, ...args ], {
		cwd: root,
		encoding: 'utf8',
	} );

	if ( result.status !== 0 ) {
		process.stderr.write( result.stderr || result.stdout || '' );
		process.exit( result.status || 1 );
	}

	const raw = result.stdout.trim();

	// WP-CLI can print PHP deprecations before the JSON payload; keep only the
	// array/object slice.
	const start = raw.search( /[[{]/ );
	const end   = Math.max( raw.lastIndexOf( ']' ), raw.lastIndexOf( '}' ) );

	if ( start === -1 || end < start ) {
		return [];
	}

	return JSON.parse( raw.slice( start, end + 1 ) );
}

function ensurePluginCheck() {
	const installed = wpJson( [
		'plugin',
		'list',
		'--name=plugin-check',
		'--fields=name,status,version,update_version',
		'--format=json',
	] );

	if ( ! installed.length ) {
		console.log( 'Installing Plugin Check...' );
		const result = wp( [ 'plugin', 'install', 'plugin-check', '--activate' ] );
		if ( result.status !== 0 ) {
			process.exit( result.status || 1 );
		}
		return;
	}

	const plugin = installed[ 0 ];

	if ( 'active' !== plugin.status ) {
		console.log( 'Activating Plugin Check...' );
		const result = wp( [ 'plugin', 'activate', 'plugin-check' ] );
		if ( result.status !== 0 ) {
			process.exit( result.status || 1 );
		}
	}

	if ( process.env.GDC_SKIP_PLUGIN_CHECK_UPDATE === '1' ) {
		console.log( `Plugin Check: ${ plugin.version } (update skipped)` );
		return;
	}

	if ( ! plugin.update_version ) {
		console.log( `Plugin Check: ${ plugin.version } (latest)` );
		return;
	}

	console.log( `Updating Plugin Check ${ plugin.version } -> ${ plugin.update_version }...` );
	const result = wp( [ 'plugin', 'update', 'plugin-check' ] );
	if ( result.status !== 0 ) {
		process.exit( result.status || 1 );
	}
}

ensurePluginCheck();

const checks = [
	[ 'Plugin Check' ],
	[ 'Plugin Check (update mode)', '--mode=update' ],
];

let failed = false;

for ( const [ label, mode ] of checks ) {
	console.log( `\n${ label }` );
	const args = [ 'plugin', 'check', 'globus-debug-control', '--format=table' ];
	if ( mode ) {
		args.push( mode );
	}

	// Plugin Check exits 0 even when it reports errors, so the table must be
	// inspected. Rows are: line<TAB>column<TAB>type<TAB>code<TAB>message.
	const result = spawnSync( 'php', [ wpCli, `--path=${ sandbox }`, ...args ], {
		cwd: root,
		encoding: 'utf8',
	} );

	if ( result.stdout ) {
		process.stdout.write( result.stdout );
	}
	if ( result.stderr ) {
		process.stderr.write( result.stderr );
	}

	if ( result.status !== 0 ) {
		failed = true;
		continue;
	}

	const errors = ( result.stdout.match( /^\d+\t\d+\tERROR\t/gm ) || [] ).length;
	if ( errors > 0 ) {
		console.error( `${ label }: ${ errors } error(s) found.` );
		failed = true;
	}
}

if ( failed ) {
	process.exit( 1 );
}

console.log( '\nPlugin Check passed.' );

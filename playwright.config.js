/**
 * Playwright end-to-end tests for the admin screens.
 *
 * Runs against wp-env by default (http://localhost:8888, admin / password). Override with
 * WP_BASE_URL, WP_USERNAME and WP_PASSWORD.
 */
const { defineConfig } = require( '@playwright/test' );

module.exports = defineConfig( {
	testDir: './tests/e2e',
	timeout: 60_000,
	retries: process.env.CI ? 1 : 0,
	workers: 1,
	reporter: process.env.CI ? [ [ 'github' ], [ 'list' ] ] : 'list',
	globalSetup: require.resolve( './tests/e2e/global-setup.js' ),
	use: {
		baseURL: ( process.env.WP_BASE_URL || 'http://localhost:8888' ).replace(
			/\/?$/,
			'/'
		),
		storageState: 'artifacts/storage-state.json',
		screenshot: 'only-on-failure',
		trace: 'retain-on-failure',
	},
	outputDir: 'artifacts/test-results',
} );

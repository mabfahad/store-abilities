/**
 * Logs in once and saves the session for every test.
 */
const { chromium } = require( '@playwright/test' );

module.exports = async ( config ) => {
	const { baseURL, storageState } = config.projects[ 0 ].use;
	if ( process.env.E2E_STORAGE_STATE ) {
		// A ready-made session (e.g. from a local site) instead of logging in.
		require( 'fs' ).copyFileSync(
			process.env.E2E_STORAGE_STATE,
			storageState
		);
		return;
	}
	const browser = await chromium.launch();
	const page = await browser.newPage( { baseURL } );
	await page.goto( 'wp-login.php' );
	await page.fill( '#user_login', process.env.WP_USERNAME || 'admin' );
	await page.fill( '#user_pass', process.env.WP_PASSWORD || 'password' );
	await page.click( '#wp-submit' );
	await page.waitForURL( /wp-admin/ );
	await page.context().storageState( { path: storageState } );
	await browser.close();
};

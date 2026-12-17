/**
 * WooCommerce > AI Abilities.
 */
const { test, expect } = require( '@playwright/test' );

// Relative, so a base URL with a path (http://localhost/mysite/) keeps it.
const PAGE = 'wp-admin/admin.php?page=store-abilities';

test.describe( 'AI Abilities admin', () => {
	test.beforeEach( async ( { page } ) => {
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.errors = errors;
		await page.goto( PAGE );
		await expect(
			page.getByRole( 'heading', { name: 'AI Abilities' } )
		).toBeVisible();
	} );

	test.afterEach( async ( { page } ) => {
		expect( page.errors, 'no JavaScript errors' ).toEqual( [] );
	} );

	test( 'overview shows stats and the kill switch', async ( { page } ) => {
		await expect( page.getByText( 'Calls today' ) ).toBeVisible();
		await expect( page.getByText( 'Pending approvals' ) ).toBeVisible();
		await expect(
			page.getByRole( 'button', {
				name: /Pause all AI access|Resume AI access/,
			} )
		).toBeVisible();
	} );

	test( 'pause and resume', async ( { page } ) => {
		const pause = page.getByRole( 'button', {
			name: 'Pause all AI access',
		} );
		const resume = page.getByRole( 'button', { name: 'Resume AI access' } );
		if ( await resume.isVisible() ) {
			await resume.click();
		}
		await pause.click();
		await expect( resume ).toBeVisible();
		await resume.click();
		await expect( pause ).toBeVisible();
	} );

	test( 'abilities tab lists our abilities with switches', async ( {
		page,
	} ) => {
		await page.getByRole( 'tab', { name: 'Abilities' } ).click();
		const table = page.locator( '.sa-abilities-table' );
		await expect(
			table.getByText( 'store-abilities/order-diagnose' )
		).toBeVisible();
		await expect(
			table.getByText( 'store-abilities/coupon-create' )
		).toBeVisible();
		await page.getByLabel( 'Type' ).selectOption( 'write' );
		await expect(
			table.getByText( 'store-abilities/order-diagnose' )
		).toBeHidden();
	} );

	test( 'hourly limit saves on blur', async ( { page } ) => {
		await page.getByRole( 'tab', { name: 'Abilities' } ).click();
		const field = page.getByLabel(
			'Calls per hour for Store health check'
		);
		const original = await field.inputValue();

		await field.fill( '37' );
		await field.blur();
		await page.waitForResponse(
			( r ) =>
				r.url().includes( 'abilities' ) &&
				r.request().method() === 'POST'
		);
		await page.reload();
		await page.getByRole( 'tab', { name: 'Abilities' } ).click();
		await expect( field ).toHaveValue( '37' );

		await field.fill( original );
		await field.blur();
		await page.waitForResponse(
			( r ) =>
				r.url().includes( 'abilities' ) &&
				r.request().method() === 'POST'
		);
	} );

	test( 'activity log and settings load', async ( { page } ) => {
		await page.getByRole( 'tab', { name: /^Activity log/ } ).click();
		await expect( page.getByLabel( 'Period' ) ).toBeVisible();

		await page.getByRole( 'tab', { name: /^Settings/ } ).click();
		await expect( page.getByLabel( 'Redaction level' ) ).toHaveValue(
			/strict|partial|off/
		);
		await page.getByRole( 'button', { name: 'Save settings' } ).click();
		// The notice, not the copy announced to screen readers.
		await expect(
			page.locator( '.components-notice' ).getByText( 'Settings saved.' )
		).toBeVisible();
	} );

	test( 'approvals tab', async ( { page } ) => {
		await page.getByRole( 'tab', { name: /^Approvals/ } ).click();
		await expect( page.getByLabel( 'Show' ) ).toHaveValue( 'pending' );
	} );

	test( 'connect wizard opens', async ( { page } ) => {
		await page
			.getByRole( 'button', { name: /Connect/ } )
			.first()
			.click();
		const dialog = page.getByRole( 'dialog', {
			name: 'Connect an AI client',
		} );
		await expect( dialog ).toBeVisible();
		await expect(
			dialog.getByRole( 'button', { name: 'Claude Desktop' } )
		).toBeVisible();
		await dialog.getByRole( 'button', { name: 'Close' } ).click();
		await expect( dialog ).toBeHidden();
	} );
} );

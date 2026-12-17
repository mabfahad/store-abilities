/**
 * Entry point for WooCommerce > AI Abilities.
 */
import { createRoot } from '@wordpress/element';

import App from './App';
import './style.scss';

const root = document.getElementById( 'store-abilities-root' );
if ( root ) {
	createRoot( root ).render( <App /> );
}

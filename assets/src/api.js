/**
 * Thin wrappers around apiFetch for the store-abilities/v1 routes.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const base = `/${ window.storeAbilities?.namespace || 'store-abilities/v1' }`;

export const get = ( path, query = {} ) =>
	apiFetch( { path: addQueryArgs( base + path, query ) } );

export const getWithTotal = async ( path, query = {} ) => {
	const response = await apiFetch( {
		path: addQueryArgs( base + path, query ),
		parse: false,
	} );
	return {
		items: await response.json(),
		total: Number( response.headers.get( 'X-WP-Total' ) || 0 ),
		pages: Number( response.headers.get( 'X-WP-TotalPages' ) || 1 ),
	};
};

export const post = ( path, data = {} ) =>
	apiFetch( { path: base + path, method: 'POST', data } );

export const del = ( path ) =>
	apiFetch( { path: base + path, method: 'DELETE' } );

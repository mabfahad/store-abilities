/**
 * Formatting helpers.
 */
import { __, _n, sprintf } from '@wordpress/i18n';

/**
 * "4 min ago", "2 h ago", "3 days ago" from a Unix timestamp.
 *
 * @param {number} ts  Unix seconds.
 * @param {number} now Unix seconds (defaults to the browser clock).
 */
export function timeAgo( ts, now = Date.now() / 1000 ) {
	if ( ! ts ) {
		return __( 'never', 'store-abilities' );
	}
	const s = Math.max( 0, Math.round( now - ts ) );
	if ( s < 60 ) {
		return __( 'just now', 'store-abilities' );
	}
	if ( s < 3600 ) {
		const m = Math.round( s / 60 );
		return sprintf(
			/* translators: %d: minutes */
			_n( '%d min ago', '%d min ago', m, 'store-abilities' ),
			m
		);
	}
	if ( s < 86400 ) {
		const h = Math.round( s / 3600 );
		return sprintf(
			/* translators: %d: hours */
			_n( '%d h ago', '%d h ago', h, 'store-abilities' ),
			h
		);
	}
	const d = Math.round( s / 86400 );
	return sprintf(
		/* translators: %d: days */
		_n( '%d day ago', '%d days ago', d, 'store-abilities' ),
		d
	);
}

/**
 * Local date-time string from a Unix timestamp.
 *
 * @param {number} ts Unix seconds.
 */
export function dateTime( ts ) {
	return ts ? new Date( ts * 1000 ).toLocaleString() : '';
}

/**
 * Short client name from the audit log's client_info, e.g. "mcp · Claude-Desktop/1.2" → "Claude-Desktop".
 *
 * @param {string} info client_info.
 */
export function clientName( info = '' ) {
	const [ channel, agent = '' ] = info.split( ' · ' );
	const name = agent.split( /[\/ ]/ )[ 0 ];
	return name || channel || __( 'unknown client', 'store-abilities' );
}

/**
 * Ability name without the namespace when it is ours.
 *
 * @param {string} name Ability name.
 */
export function shortAbility( name = '' ) {
	return name.startsWith( 'store-abilities/' ) ? name.slice( 16 ) : name;
}

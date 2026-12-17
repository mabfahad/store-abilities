/**
 * Connect wizard: agent user → application password → client config → first call.
 */
import {
	Button,
	ExternalLink,
	Modal,
	Notice,
	Spinner,
} from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { del, get, post } from '../api';
import { ErrorNotice, Loading } from '../components/Loading';
import { clientName, dateTime } from '../utils';

const PROXY = '@automattic/mcp-wordpress-remote@latest';

const CLIENTS = [
	{ id: 'claude-desktop', label: 'Claude Desktop' },
	{ id: 'claude-code', label: 'Claude Code' },
	{ id: 'cursor', label: 'Cursor / VS Code' },
	{ id: 'http', label: __( 'Other (HTTP)', 'store-abilities' ) },
];

/**
 * Builds the config text for a client.
 *
 * @param {string} client Client ID.
 * @param {Object} creds  { username, password, endpoint }.
 * @param {string} server Server name in the client.
 */
export function clientConfig( client, creds, server ) {
	const env = {
		WP_API_URL: creds.endpoint,
		WP_API_USERNAME: creds.username,
		WP_API_PASSWORD: creds.password,
	};
	const stdio = { command: 'npx', args: [ '-y', PROXY ], env };
	switch ( client ) {
		case 'claude-code':
			return [
				`claude mcp add ${ server } \\`,
				`  --env WP_API_URL=${ creds.endpoint } \\`,
				`  --env WP_API_USERNAME=${ creds.username } \\`,
				`  --env WP_API_PASSWORD='${ creds.password }' \\`,
				`  -- npx -y ${ PROXY }`,
			].join( '\n' );
		case 'http':
			return [
				`POST ${ creds.endpoint }`,
				`Authorization: Basic ${ window.btoa(
					`${ creds.username }:${ creds.password.replace(
						/ /g,
						''
					) }`
				) }`,
				'Content-Type: application/json',
			].join( '\n' );
		default:
			return JSON.stringify(
				{ mcpServers: { [ server ]: stdio } },
				null,
				2
			);
	}
}

const INSTRUCTIONS = {
	'claude-desktop': __(
		'Open Claude Desktop → Settings → Developer → Edit config, paste this, then restart Claude.',
		'store-abilities'
	),
	'claude-code': __( 'Run this in a terminal.', 'store-abilities' ),
	cursor: __(
		'Cursor: add this to .cursor/mcp.json. VS Code: add it to .vscode/mcp.json, renaming "mcpServers" to "servers".',
		'store-abilities'
	),
	http: __(
		'For clients that speak MCP over HTTP directly: send JSON-RPC requests to this endpoint with these headers.',
		'store-abilities'
	),
};

function stepClass( index, step ) {
	if ( index < step ) {
		return 'is-done';
	}
	return index === step ? 'is-current' : '';
}

function Steps( { step } ) {
	const labels = [
		__( 'Agent user', 'store-abilities' ),
		__( 'Password', 'store-abilities' ),
		__( 'Add to your client', 'store-abilities' ),
		__( 'Test', 'store-abilities' ),
	];
	return (
		<ol className="sa-steps">
			{ labels.map( ( label, i ) => (
				<li key={ label } className={ stepClass( i, step ) }>
					{ i + 1 } · { label } { i < step && '✓' }
				</li>
			) ) }
		</ol>
	);
}

export default function Connect( { onClose } ) {
	const [ status, setStatus ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ creds, setCreds ] = useState( null );
	const [ client, setClient ] = useState( 'claude-desktop' );
	const [ busy, setBusy ] = useState( false );
	const [ copied, setCopied ] = useState( false );
	const [ test, setTest ] = useState( null );
	const startedAt = useRef( Math.floor( Date.now() / 1000 ) );

	const refresh = () =>
		get( '/connect', { since: startedAt.current } )
			.then( setStatus )
			.catch( setError );

	useEffect( () => {
		refresh();
	}, [] );

	// Wait for the first call from the client once the config was handed out.
	useEffect( () => {
		if ( ! creds || status?.first_call ) {
			return undefined;
		}
		const timer = setInterval( refresh, 5000 );
		return () => clearInterval( timer );
	}, [ creds, status?.first_call ] );

	if ( ! status ) {
		return (
			<Modal
				title={ __( 'Connect an AI client', 'store-abilities' ) }
				onRequestClose={ onClose }
				size="large"
			>
				{ error ? <ErrorNotice error={ error } /> : <Loading /> }
			</Modal>
		);
	}

	// 0 agent user → 1 password → 2 add to client → 3 test; 4 = all done.
	let step = status.agent ? 1 : 0;
	if ( creds ) {
		step = status.first_call ? 4 : 2;
	}
	const server = `${ status.site_name }-store`;
	const config = creds ? clientConfig( client, creds, server ) : '';

	const createPassword = async () => {
		setBusy( true );
		setError( null );
		try {
			setCreds(
				await post( '/connect/password', {
					client: CLIENTS.find( ( c ) => c.id === client )?.label,
				} )
			);
			await refresh();
		} catch ( e ) {
			setError( e );
		}
		setBusy( false );
	};

	const revoke = async ( uuid ) => {
		await del( `/connect/password/${ uuid }` );
		if ( creds?.uuid === uuid ) {
			setCreds( null );
		}
		refresh();
	};

	const copy = async () => {
		await window.navigator.clipboard?.writeText( config );
		setCopied( true );
		setTimeout( () => setCopied( false ), 2000 );
	};

	const runTest = async () => {
		setTest( { running: true } );
		try {
			setTest( await post( '/connect/test' ) );
		} catch ( e ) {
			setTest( { ok: false, message: e.message } );
		}
	};

	return (
		<Modal
			title={ __( 'Connect an AI client', 'store-abilities' ) }
			onRequestClose={ onClose }
			size="large"
			className="sa-connect"
		>
			<Steps step={ step } />
			<ErrorNotice error={ error } />

			{ ! status.app_passwords_enabled && (
				<Notice status="error" isDismissible={ false }>
					{ __(
						'Application passwords are not available on this site. WordPress only allows them over HTTPS, or on development sites where WP_ENVIRONMENT_TYPE is set to "local" in wp-config.php.',
						'store-abilities'
					) }
				</Notice>
			) }
			{ ! status.mcp_adapter && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'The WordPress MCP Adapter plugin is not active, so AI clients cannot reach the abilities over MCP yet. Install and activate it, then come back.',
						'store-abilities'
					) }{ ' ' }
					<ExternalLink href="https://github.com/WordPress/mcp-adapter">
						{ __( 'MCP Adapter', 'store-abilities' ) }
					</ExternalLink>
				</Notice>
			) }

			{ ! creds && (
				<div className="sa-connect__section">
					<p>
						{ status.agent
							? sprintf(
									/* translators: %s: user login */
									__(
										'Your AI client will connect as the user %s. It can read store reports and ask for changes, but cannot change anything without your approval, and cannot sign in to the dashboard.',
										'store-abilities'
									),
									status.agent.login
							  )
							: __(
									'Your AI client will connect as a new user, "ai-agent", with a restricted AI Agent role. It can read store reports and ask for changes, but cannot change anything without your approval, and cannot sign in to the dashboard.',
									'store-abilities'
							  ) }
					</p>
					<p className="sa-client-picker">
						{ CLIENTS.map( ( c ) => (
							<Button
								key={ c.id }
								variant={
									client === c.id ? 'primary' : 'secondary'
								}
								onClick={ () => setClient( c.id ) }
							>
								{ c.label }
							</Button>
						) ) }
					</p>
					<Button
						variant="primary"
						onClick={ createPassword }
						isBusy={ busy }
						disabled={ busy || ! status.app_passwords_enabled }
					>
						{ status.agent
							? __(
									'Create a password for this client',
									'store-abilities'
							  )
							: __(
									'Create the agent user and a password',
									'store-abilities'
							  ) }
					</Button>
				</div>
			) }

			{ creds && (
				<div className="sa-connect__section">
					<h3>{ __( 'Choose your client', 'store-abilities' ) }</h3>
					<p className="sa-client-picker">
						{ CLIENTS.map( ( c ) => (
							<Button
								key={ c.id }
								variant={
									client === c.id ? 'primary' : 'secondary'
								}
								onClick={ () => setClient( c.id ) }
							>
								{ c.label }
							</Button>
						) ) }
					</p>
					<p>{ INSTRUCTIONS[ client ] }</p>
					<pre className="sa-config">{ config }</pre>
					<p>
						<Button variant="primary" onClick={ copy }>
							{ copied
								? __( 'Copied', 'store-abilities' )
								: __( 'Copy config', 'store-abilities' ) }
						</Button>{ ' ' }
						<span className="sa-muted">
							{ __(
								'The password is shown only once. Requires Node.js 22+ for the npx proxy.',
								'store-abilities'
							) }
						</span>
					</p>
				</div>
			) }

			{ creds && (
				<div className="sa-connect__section sa-connect__wait">
					{ status.first_call ? (
						<Notice status="success" isDismissible={ false }>
							{ sprintf(
								/* translators: 1: ability, 2: client */
								__(
									'Connected! First call: %1$s from %2$s.',
									'store-abilities'
								),
								status.first_call.ability,
								clientName( status.first_call.client )
							) }
						</Notice>
					) : (
						<p>
							<Spinner />{ ' ' }
							{ __(
								'Waiting for the first call from your client… Ask it: “List the store abilities you can use.”',
								'store-abilities'
							) }
						</p>
					) }
					<Button
						variant="secondary"
						onClick={ runTest }
						isBusy={ test?.running }
						disabled={ test?.running }
					>
						{ __( 'Run server-side test', 'store-abilities' ) }
					</Button>
					{ test && ! test.running && (
						<Notice
							status={ test.ok ? 'success' : 'error' }
							isDismissible={ false }
						>
							{ test.ok
								? sprintf(
										/* translators: %s: test result message */
										__(
											'The agent user can run abilities: %s',
											'store-abilities'
										),
										test.message
								  )
								: sprintf(
										/* translators: %s: error message */
										__(
											'Test failed: %s',
											'store-abilities'
										),
										test.message
								  ) }
						</Notice>
					) }
				</div>
			) }

			{ status.passwords.length > 0 && (
				<div className="sa-connect__section">
					<h3>{ __( 'Connected clients', 'store-abilities' ) }</h3>
					<table className="widefat striped sa-table">
						<thead>
							<tr>
								<th>{ __( 'Name', 'store-abilities' ) }</th>
								<th>{ __( 'Created', 'store-abilities' ) }</th>
								<th>
									{ __( 'Last used', 'store-abilities' ) }
								</th>
								<th />
							</tr>
						</thead>
						<tbody>
							{ status.passwords.map( ( p ) => (
								<tr key={ p.uuid }>
									<td>{ p.name }</td>
									<td>{ dateTime( p.created ) }</td>
									<td>
										{ p.last_used
											? dateTime( p.last_used )
											: __( 'never', 'store-abilities' ) }
									</td>
									<td>
										<Button
											variant="link"
											isDestructive
											onClick={ () => revoke( p.uuid ) }
										>
											{ __(
												'Revoke',
												'store-abilities'
											) }
										</Button>
									</td>
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			) }
		</Modal>
	);
}

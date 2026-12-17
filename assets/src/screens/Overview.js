/**
 * Overview: connection status, kill switch, today's activity, most used abilities.
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { get, post } from '../api';
import StatCard from '../components/StatCard';
import { ErrorNotice, Loading } from '../components/Loading';
import useResource from '../useResource';
import { clientName, timeAgo } from '../utils';

export default function Overview( { onConnect, onPausedChange } ) {
	const { data, error, loading, reload } = useResource( () =>
		get( '/overview' )
	);
	const [ busy, setBusy ] = useState( false );

	if ( loading && ! data ) {
		return <Loading />;
	}
	if ( error ) {
		return <ErrorNotice error={ error } onRetry={ reload } />;
	}

	const togglePause = async () => {
		setBusy( true );
		const result = await post( '/pause', { paused: ! data.paused } );
		onPausedChange?.( result.paused );
		await reload();
		setBusy( false );
	};

	const { today, yesterday, denials, pending, p95_ms: p95, top } = data;
	const diff = today.total - yesterday.total;
	const maxCalls = Math.max( 1, ...top.map( ( row ) => row.calls ) );
	const deniedNote = [
		denials.rate_limited &&
			sprintf(
				/* translators: %d: count */
				__( '%d rate-limited', 'store-abilities' ),
				denials.rate_limited
			),
		denials.disabled &&
			sprintf(
				/* translators: %d: count */
				__( '%d disabled', 'store-abilities' ),
				denials.disabled
			),
		denials.paused &&
			sprintf(
				/* translators: %d: count */
				__( '%d while paused', 'store-abilities' ),
				denials.paused
			),
		denials.forbidden &&
			sprintf(
				/* translators: %d: count */
				__( '%d not allowed', 'store-abilities' ),
				denials.forbidden
			),
	]
		.filter( Boolean )
		.join( ' · ' );

	return (
		<div className="sa-overview">
			{ data.paused && (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'AI access is paused. Every ability call is refused until you resume it.',
						'store-abilities'
					) }
				</Notice>
			) }

			<Card className="sa-connection">
				<CardBody>
					<span
						className={ `sa-dot ${
							data.last_call ? 'is-ok' : 'is-idle'
						}` }
					/>
					<div className="sa-connection__text">
						{ data.last_call ? (
							<>
								<strong>
									{ __( 'Connected.', 'store-abilities' ) }
								</strong>{ ' ' }
								{ sprintf(
									/* translators: 1: time ago, 2: client name, 3: user login */
									__(
										'Last call %1$s from %2$s as user %3$s.',
										'store-abilities'
									),
									timeAgo( data.last_call.ts, data.now ),
									clientName( data.last_call.client ),
									data.last_call.user || '?'
								) }
							</>
						) : (
							<>
								<strong>
									{ __(
										'Not connected yet.',
										'store-abilities'
									) }
								</strong>{ ' ' }
								{ __(
									'Connect Claude, ChatGPT or another MCP client to start.',
									'store-abilities'
								) }
							</>
						) }
					</div>
					<div className="sa-connection__actions">
						<Button variant="secondary" onClick={ onConnect }>
							{ data.last_call
								? __(
										'Connect another client',
										'store-abilities'
								  )
								: __(
										'Connect an AI client',
										'store-abilities'
								  ) }
						</Button>
						<Button
							variant={ data.paused ? 'primary' : 'secondary' }
							isDestructive={ ! data.paused }
							isBusy={ busy }
							disabled={ busy }
							onClick={ togglePause }
						>
							{ data.paused
								? __( 'Resume AI access', 'store-abilities' )
								: __(
										'Pause all AI access',
										'store-abilities'
								  ) }
						</Button>
					</div>
				</CardBody>
			</Card>

			<div className="sa-stats">
				<StatCard
					label={ __( 'Calls today', 'store-abilities' ) }
					value={ today.total }
					note={ sprintf(
						/* translators: %s: signed difference, e.g. +12 */
						__( '%s vs yesterday', 'store-abilities' ),
						( diff >= 0 ? '▲ ' : '▼ ' ) + Math.abs( diff )
					) }
				/>
				<StatCard
					label={ __( 'Denied', 'store-abilities' ) }
					value={ today.denied }
					note={ deniedNote || __( 'none today', 'store-abilities' ) }
					tone={ today.denied ? 'warning' : '' }
				/>
				<StatCard
					label={ __( 'Pending approvals', 'store-abilities' ) }
					value={ pending.count }
					note={
						pending.oldest_ts
							? sprintf(
									/* translators: %s: time ago */
									__( 'oldest %s', 'store-abilities' ),
									timeAgo( pending.oldest_ts, data.now )
							  )
							: __( 'nothing waiting', 'store-abilities' )
					}
					tone={ pending.count ? 'warning' : '' }
				/>
				<StatCard
					label={ __( 'p95 latency', 'store-abilities' ) }
					value={ null === p95 ? '–' : `${ p95 } ms` }
					note={ __( 'last 24 h', 'store-abilities' ) }
				/>
			</div>

			<Card>
				<CardHeader>
					<h2 className="sa-card-title">
						{ __(
							'Most used abilities (7 days)',
							'store-abilities'
						) }
					</h2>
				</CardHeader>
				<CardBody>
					{ top.length ? (
						<table className="widefat striped sa-table">
							<thead>
								<tr>
									<th>
										{ __( 'Ability', 'store-abilities' ) }
									</th>
									<th className="num">
										{ __( 'Calls', 'store-abilities' ) }
									</th>
									<th className="num">
										{ __( 'Errors', 'store-abilities' ) }
									</th>
									<th>
										{ __( 'Share', 'store-abilities' ) }
									</th>
								</tr>
							</thead>
							<tbody>
								{ top.map( ( row ) => (
									<tr key={ row.ability }>
										<td>
											<code>{ row.ability }</code>
										</td>
										<td className="num">{ row.calls }</td>
										<td className="num">{ row.errors }</td>
										<td>
											<span
												className="sa-bar"
												style={ {
													width: `${ Math.round(
														( row.calls /
															maxCalls ) *
															100
													) }%`,
												} }
											/>
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
					) : (
						<p>
							{ __(
								'No calls in the last 7 days.',
								'store-abilities'
							) }
						</p>
					) }
				</CardBody>
			</Card>
		</div>
	);
}

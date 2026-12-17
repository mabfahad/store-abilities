/**
 * Approvals: write requests wait here as drafts. Nothing goes live until a human approves it.
 */
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	Notice,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { get, post } from '../api';
import { ErrorNotice, Loading } from '../components/Loading';
import useResource from '../useResource';
import { timeAgo } from '../utils';

function expiresIn( ts ) {
	const hours = Math.round( ( ts - Date.now() / 1000 ) / 3600 );
	return hours <= 0
		? __( 'expires soon', 'store-abilities' )
		: /* translators: %d: hours */ sprintf(
				__( 'expires in %d h', 'store-abilities' ),
				hours
		  );
}

function Request( { item, onDecided } ) {
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( '' );
	const [ error, setError ] = useState( null );
	const preview = item.preview || {};
	const guardrails = preview.guardrails || [];
	const isPending = 'pending' === item.status;

	const decide = async ( decision ) => {
		setBusy( decision );
		setError( null );
		try {
			await post( `/approvals/${ item.id }/${ decision }`, { note } );
			onDecided();
		} catch ( e ) {
			setError( e );
		}
		setBusy( '' );
	};

	return (
		<Card className="sa-request">
			<CardHeader>
				<div>
					<span className="sa-pill is-write">
						{ __( 'write', 'store-abilities' ) }
					</span>{ ' ' }
					<strong>
						{ preview.title || item.ability } · #{ item.id }
					</strong>{ ' ' }
					<span className="sa-muted">
						{ sprintf(
							/* translators: 1: user, 2: time ago */
							__( 'requested by %1$s · %2$s', 'store-abilities' ),
							item.requested_login ||
								__( 'unknown', 'store-abilities' ),
							timeAgo( item.created_ts )
						) }
						{ isPending && ` · ${ expiresIn( item.expires_ts ) }` }
					</span>
				</div>
				{ ! isPending && (
					<span
						className={ `sa-status is-${
							'approved' === item.status ? 'ok' : 'denied'
						}` }
					>
						{ item.status }
					</span>
				) }
			</CardHeader>
			<CardBody>
				<ErrorNotice error={ error } />
				<table className="widefat sa-table sa-request-table">
					<thead>
						<tr>
							<th>{ __( 'Field', 'store-abilities' ) }</th>
							<th>{ __( 'Value', 'store-abilities' ) }</th>
						</tr>
					</thead>
					<tbody>
						{ ( preview.fields || [] ).map( ( field ) => (
							<tr key={ field.field }>
								<td>{ field.field }</td>
								<td>
									<code>{ field.value }</code>
								</td>
							</tr>
						) ) }
					</tbody>
				</table>

				{ guardrails.length > 0 && (
					<ul className="sa-guardrails">
						{ guardrails.map( ( g ) => (
							<li
								key={ g.rule }
								className={ g.ok ? 'is-ok' : 'is-fail' }
							>
								{ g.message }
							</li>
						) ) }
					</ul>
				) }

				{ preview.reason && (
					<p className="sa-reason">
						<strong>
							{ __( "Agent's reason:", 'store-abilities' ) }
						</strong>{ ' ' }
						“{ preview.reason }”
					</p>
				) }

				{ isPending ? (
					<div className="sa-request__actions">
						<TextControl
							__nextHasNoMarginBottom
							__next40pxDefaultSize
							label={ __( 'Note (optional)', 'store-abilities' ) }
							hideLabelFromVision
							placeholder={ __(
								'Note (optional)',
								'store-abilities'
							) }
							value={ note }
							onChange={ setNote }
						/>
						<Button
							variant="primary"
							isBusy={ 'approve' === busy }
							disabled={ !! busy }
							onClick={ () => decide( 'approve' ) }
						>
							{ 'shop_coupon' === item.object_type
								? __( 'Approve & publish', 'store-abilities' )
								: __( 'Approve & run', 'store-abilities' ) }
						</Button>
						{ item.edit_url && (
							<Button
								variant="secondary"
								href={ item.edit_url }
								target="_blank"
							>
								{ __( 'Edit draft', 'store-abilities' ) }
							</Button>
						) }
						<Button
							variant="secondary"
							isDestructive
							isBusy={ 'reject' === busy }
							disabled={ !! busy }
							onClick={ () => decide( 'reject' ) }
						>
							{ __( 'Reject', 'store-abilities' ) }
						</Button>
					</div>
				) : (
					item.note && (
						<p className="sa-muted">
							{ __( 'Note:', 'store-abilities' ) } { item.note }
						</p>
					)
				) }
			</CardBody>
		</Card>
	);
}

export default function Approvals( { onCountChange } ) {
	const [ status, setStatus ] = useState( 'pending' );
	const { data, error, loading, reload } = useResource(
		() => get( '/approvals', { status } ),
		[ status ]
	);

	const decided = async () => {
		await reload();
		const pending = await get( '/approvals', { status: 'pending' } );
		onCountChange?.( pending.length );
	};

	return (
		<div className="sa-approvals">
			<div className="sa-filters">
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Show', 'store-abilities' ) }
					value={ status }
					onChange={ setStatus }
					options={ [
						{
							label: __( 'Pending', 'store-abilities' ),
							value: 'pending',
						},
						{
							label: __( 'Approved', 'store-abilities' ),
							value: 'approved',
						},
						{
							label: __( 'Rejected', 'store-abilities' ),
							value: 'rejected',
						},
						{
							label: __( 'Expired', 'store-abilities' ),
							value: 'expired',
						},
						{ label: __( 'All', 'store-abilities' ), value: 'all' },
					] }
				/>
			</div>
			<ErrorNotice error={ error } onRetry={ reload } />
			{ loading && ! data && <Loading /> }
			{ data && ! data.length && (
				<Notice status="info" isDismissible={ false }>
					{ 'pending' === status
						? __(
								'Nothing is waiting for approval.',
								'store-abilities'
						  )
						: __( 'No requests.', 'store-abilities' ) }
				</Notice>
			) }
			{ ( data || [] ).map( ( item ) => (
				<Request key={ item.id } item={ item } onDecided={ decided } />
			) ) }
		</div>
	);
}

/**
 * Activity log: every call, including denials and errors. Filter, page, export CSV,
 * and open a row to see the full redacted input and result.
 */
import { Button, Modal, SelectControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { get, getWithTotal } from '../api';
import { ErrorNotice, Loading } from '../components/Loading';
import useResource from '../useResource';
import { dateTime, shortAbility } from '../utils';

const PER_PAGE = 50;

const STATUS_LABELS = {
	ok: __( 'ok', 'store-abilities' ),
	denied: __( 'denied', 'store-abilities' ),
	error: __( 'error', 'store-abilities' ),
	pending: __( 'pending', 'store-abilities' ),
};

function toCsv( rows ) {
	const columns = [
		'created_at',
		'status',
		'ability',
		'user',
		'input_json',
		'result_summary',
		'duration_ms',
		'client_info',
	];
	const escape = ( value ) =>
		`"${ String( value ?? '' ).replace( /"/g, '""' ) }"`;
	return [
		columns.join( ',' ),
		...rows.map( ( row ) =>
			columns.map( ( c ) => escape( row[ c ] ) ).join( ',' )
		),
	].join( '\n' );
}

export default function Activity( { abilities = [] } ) {
	const [ hours, setHours ] = useState( '24' );
	const [ status, setStatus ] = useState( '' );
	const [ ability, setAbility ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ open, setOpen ] = useState( null );
	const [ exporting, setExporting ] = useState( false );

	const filters = { hours, status, ability };
	const { data, error, loading, reload } = useResource(
		() =>
			getWithTotal( '/activity', {
				...filters,
				page,
				per_page: PER_PAGE,
			} ),
		[ hours, status, ability, page ]
	);

	const setFilter = ( setter ) => ( value ) => {
		setPage( 1 );
		setter( value );
	};

	const exportCsv = async () => {
		setExporting( true );
		const { items } = await getWithTotal( '/activity', {
			...filters,
			per_page: 1000,
		} );
		const blob = new Blob( [ toCsv( items ) ], { type: 'text/csv' } );
		const link = document.createElement( 'a' );
		link.href = URL.createObjectURL( blob );
		link.download = `store-abilities-activity-${ new Date()
			.toISOString()
			.slice( 0, 10 ) }.csv`;
		link.click();
		URL.revokeObjectURL( link.href );
		setExporting( false );
	};

	const openRow = async ( id ) => setOpen( await get( `/activity/${ id }` ) );

	return (
		<div className="sa-activity">
			<div className="sa-filters">
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Period', 'store-abilities' ) }
					value={ hours }
					onChange={ setFilter( setHours ) }
					options={ [
						{
							label: __( 'Last hour', 'store-abilities' ),
							value: '1',
						},
						{
							label: __( 'Last 24 hours', 'store-abilities' ),
							value: '24',
						},
						{
							label: __( 'Last 7 days', 'store-abilities' ),
							value: '168',
						},
						{
							label: __( 'Last 30 days', 'store-abilities' ),
							value: '720',
						},
					] }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Status', 'store-abilities' ) }
					value={ status }
					onChange={ setFilter( setStatus ) }
					options={ [
						{ label: __( 'All', 'store-abilities' ), value: '' },
						...Object.entries( STATUS_LABELS ).map(
							( [ value, label ] ) => ( { value, label } )
						),
					] }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Ability', 'store-abilities' ) }
					value={ ability }
					onChange={ setFilter( setAbility ) }
					options={ [
						{ label: __( 'All', 'store-abilities' ), value: '' },
						...abilities.map( ( name ) => ( {
							label: name,
							value: name,
						} ) ),
					] }
				/>
				<div className="sa-filters__spacer" />
				<Button
					variant="secondary"
					onClick={ exportCsv }
					isBusy={ exporting }
					disabled={ exporting || ! data?.total }
				>
					{ __( 'Export CSV', 'store-abilities' ) }
				</Button>
			</div>

			<ErrorNotice error={ error } onRetry={ reload } />
			{ loading && ! data ? (
				<Loading />
			) : (
				<table className="widefat striped sa-table sa-activity-table">
					<thead>
						<tr>
							<th>{ __( 'Time', 'store-abilities' ) }</th>
							<th>{ __( 'Status', 'store-abilities' ) }</th>
							<th>{ __( 'Ability', 'store-abilities' ) }</th>
							<th>{ __( 'User', 'store-abilities' ) }</th>
							<th>
								{ __( 'Input (redacted)', 'store-abilities' ) }
							</th>
							<th>{ __( 'Result', 'store-abilities' ) }</th>
							<th className="num">
								{ __( 'ms', 'store-abilities' ) }
							</th>
						</tr>
					</thead>
					<tbody>
						{ ( data?.items || [] ).map( ( row ) => (
							<tr
								key={ row.id }
								className="is-clickable"
								onClick={ () => openRow( row.id ) }
							>
								<td title={ row.created_at + ' UTC' }>
									{ dateTime( row.ts ) }
								</td>
								<td>
									<span
										className={ `sa-status is-${ row.status }` }
									>
										{ STATUS_LABELS[ row.status ] ||
											row.status }
									</span>
								</td>
								<td>{ shortAbility( row.ability ) }</td>
								<td>{ row.user }</td>
								<td className="sa-truncate">
									<code>{ row.input_json }</code>
								</td>
								<td className="sa-truncate">
									{ row.result_summary }
								</td>
								<td className="num">{ row.duration_ms }</td>
							</tr>
						) ) }
						{ data && ! data.items.length && (
							<tr>
								<td colSpan="7">
									{ __(
										'No calls match these filters.',
										'store-abilities'
									) }
								</td>
							</tr>
						) }
					</tbody>
				</table>
			) }

			{ data && data.pages > 1 && (
				<div className="sa-pager">
					<Button
						variant="secondary"
						disabled={ page <= 1 }
						onClick={ () => setPage( page - 1 ) }
					>
						{ __( 'Previous', 'store-abilities' ) }
					</Button>
					<span>
						{ sprintf(
							/* translators: 1: page, 2: pages, 3: total rows */
							__(
								'Page %1$d of %2$d (%3$d calls)',
								'store-abilities'
							),
							page,
							data.pages,
							data.total
						) }
					</span>
					<Button
						variant="secondary"
						disabled={ page >= data.pages }
						onClick={ () => setPage( page + 1 ) }
					>
						{ __( 'Next', 'store-abilities' ) }
					</Button>
				</div>
			) }

			{ open && (
				<Modal
					title={ sprintf(
						/* translators: 1: ability, 2: call id */
						__( '%1$s · call #%2$d', 'store-abilities' ),
						open.ability,
						open.id
					) }
					onRequestClose={ () => setOpen( null ) }
					size="medium"
				>
					<dl className="sa-detail">
						<dt>{ __( 'Time (UTC)', 'store-abilities' ) }</dt>
						<dd>{ open.created_at }</dd>
						<dt>{ __( 'Status', 'store-abilities' ) }</dt>
						<dd>{ open.status }</dd>
						<dt>{ __( 'Source', 'store-abilities' ) }</dt>
						<dd>
							{ 'ours' === open.source
								? 'Store Abilities'
								: 'WooCommerce' }
						</dd>
						<dt>{ __( 'Client', 'store-abilities' ) }</dt>
						<dd>{ open.client_info }</dd>
						<dt>{ __( 'Duration', 'store-abilities' ) }</dt>
						<dd>{ open.duration_ms } ms</dd>
						<dt>{ __( 'Input (redacted)', 'store-abilities' ) }</dt>
						<dd>
							<pre>
								{ JSON.stringify(
									JSON.parse( open.input_json || 'null' ),
									null,
									2
								) }
							</pre>
						</dd>
						<dt>{ __( 'Result', 'store-abilities' ) }</dt>
						<dd>{ open.result_summary }</dd>
					</dl>
				</Modal>
			) }
		</div>
	);
}

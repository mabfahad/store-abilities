/**
 * Abilities: every ability the agent can reach, ours and WooCommerce's, with a switch,
 * a rate limit and the approval setting.
 */
import {
	SearchControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { get, post } from '../api';
import { ErrorNotice, Loading } from '../components/Loading';
import useResource from '../useResource';

/**
 * Hourly limit input: edits stay local until the field loses focus.
 *
 * @param {Object}   props          Props.
 * @param {string}   props.label    Ability label, for screen readers.
 * @param {number}   props.value    Saved limit.
 * @param {boolean}  props.disabled Whether a save is running.
 * @param {Function} props.onSave   Called with the new limit.
 */
function RateLimitField( { label, value, disabled, onSave } ) {
	const [ draft, setDraft ] = useState( String( value ) );
	useEffect( () => setDraft( String( value ) ), [ value ] );

	return (
		<TextControl
			__nextHasNoMarginBottom
			__next40pxDefaultSize
			type="number"
			min={ 0 }
			max={ 10000 }
			label={ sprintf(
				/* translators: %s: ability label */
				__( 'Calls per hour for %s', 'store-abilities' ),
				label
			) }
			hideLabelFromVision
			value={ draft }
			disabled={ disabled }
			onChange={ setDraft }
			onBlur={ () => {
				const next = parseInt( draft, 10 );
				if ( Number.isNaN( next ) || next < 0 ) {
					setDraft( String( value ) );
				} else if ( next !== value ) {
					onSave( Math.min( next, 10000 ) );
				}
			} }
		/>
	);
}

export default function Abilities() {
	const { data, setData, error, loading, reload } = useResource( () =>
		get( '/abilities' )
	);
	const [ search, setSearch ] = useState( '' );
	const [ source, setSource ] = useState( '' );
	const [ type, setType ] = useState( '' );
	const [ saving, setSaving ] = useState( '' );
	const [ saveError, setSaveError ] = useState( null );

	const rows = useMemo( () => {
		const term = search.trim().toLowerCase();
		return ( data || [] ).filter(
			( row ) =>
				( ! source || row.source === source ) &&
				( ! type || row.type === type ) &&
				( ! term ||
					row.name.toLowerCase().includes( term ) ||
					row.label.toLowerCase().includes( term ) )
		);
	}, [ data, search, source, type ] );

	if ( loading && ! data ) {
		return <Loading />;
	}

	const save = async ( name, change ) => {
		setSaving( name );
		setSaveError( null );
		try {
			setData( await post( '/abilities', { name, ...change } ) );
		} catch ( e ) {
			setSaveError( e );
		}
		setSaving( '' );
	};

	return (
		<div className="sa-abilities">
			<ErrorNotice error={ error || saveError } onRetry={ reload } />
			<div className="sa-filters">
				<SearchControl
					__nextHasNoMarginBottom
					label={ __( 'Search abilities', 'store-abilities' ) }
					value={ search }
					onChange={ setSearch }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Source', 'store-abilities' ) }
					value={ source }
					onChange={ setSource }
					options={ [
						{ label: __( 'All', 'store-abilities' ), value: '' },
						{
							label: __( 'Store Abilities', 'store-abilities' ),
							value: 'ours',
						},
						{
							label: __( 'WooCommerce', 'store-abilities' ),
							value: 'core',
						},
					] }
				/>
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Type', 'store-abilities' ) }
					value={ type }
					onChange={ setType }
					options={ [
						{ label: __( 'All', 'store-abilities' ), value: '' },
						{
							label: __( 'Read', 'store-abilities' ),
							value: 'read',
						},
						{
							label: __( 'Write', 'store-abilities' ),
							value: 'write',
						},
					] }
				/>
			</div>

			<table className="widefat striped sa-table sa-abilities-table">
				<thead>
					<tr>
						<th className="toggle">
							{ __( 'On', 'store-abilities' ) }
						</th>
						<th>{ __( 'Ability', 'store-abilities' ) }</th>
						<th>{ __( 'Source', 'store-abilities' ) }</th>
						<th>{ __( 'Type', 'store-abilities' ) }</th>
						<th className="limit">
							{ __( 'Limit / hr', 'store-abilities' ) }
						</th>
						<th>{ __( 'Approval', 'store-abilities' ) }</th>
						<th className="num">
							{ __( 'Calls (7d)', 'store-abilities' ) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ rows.map( ( row ) => (
						<tr
							key={ row.name }
							className={ row.enabled ? '' : 'is-off' }
						>
							<td className="toggle">
								<ToggleControl
									__nextHasNoMarginBottom
									label={
										<span className="screen-reader-text">
											{ row.label }
										</span>
									}
									checked={ row.enabled }
									disabled={ saving === row.name }
									onChange={ ( enabled ) =>
										save( row.name, { enabled } )
									}
								/>
							</td>
							<td>
								<strong>{ row.label }</strong>
								{ row.destructive && (
									<span className="sa-destructive">
										{ ' ⚠ ' }
										{ __(
											'destructive',
											'store-abilities'
										) }
									</span>
								) }
								<div className="sa-muted">
									<code>{ row.name }</code>
								</div>
							</td>
							<td>
								<span
									className={ `sa-pill is-${ row.source }` }
								>
									{ 'ours' === row.source
										? __(
												'Store Abilities',
												'store-abilities'
										  )
										: __(
												'WooCommerce',
												'store-abilities'
										  ) }
								</span>
							</td>
							<td>
								<span className={ `sa-pill is-${ row.type }` }>
									{ 'read' === row.type
										? __( 'read', 'store-abilities' )
										: __( 'write', 'store-abilities' ) }
								</span>
							</td>
							<td className="limit">
								<RateLimitField
									label={ row.label }
									value={ row.rate_limit }
									disabled={ saving === row.name }
									onSave={ ( limit ) =>
										save( row.name, { rate_limit: limit } )
									}
								/>
							</td>
							<td>
								{ 'read' === row.type ? (
									<span className="sa-muted">
										{ __( 'n/a', 'store-abilities' ) }
									</span>
								) : (
									<strong>
										{ __( 'Required', 'store-abilities' ) }
									</strong>
								) }
							</td>
							<td className="num">{ row.calls_7d }</td>
						</tr>
					) ) }
					{ ! rows.length && (
						<tr>
							<td colSpan="7">
								{ __(
									'No abilities match.',
									'store-abilities'
								) }
							</td>
						</tr>
					) }
				</tbody>
			</table>
			<p className="description">
				{ __(
					'Limits are calls per hour per user; 0 means unlimited. Write abilities always wait for your approval. Destructive abilities start switched off.',
					'store-abilities'
				) }
			</p>
		</div>
	);
}

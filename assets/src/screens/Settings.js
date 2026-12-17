/**
 * Settings: redaction level, log retention, approval expiry and coupon guardrails.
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
import { __ } from '@wordpress/i18n';

import { get, post } from '../api';
import { ErrorNotice, Loading } from '../components/Loading';
import useResource from '../useResource';

export default function Settings() {
	const { data, setData, error, loading, reload } = useResource( () =>
		get( '/settings' )
	);
	const [ saving, setSaving ] = useState( false );
	const [ saved, setSaved ] = useState( false );
	const [ saveError, setSaveError ] = useState( null );

	if ( loading && ! data ) {
		return <Loading />;
	}
	if ( ! data ) {
		return <ErrorNotice error={ error } onRetry={ reload } />;
	}

	const set = ( key ) => ( value ) => {
		setSaved( false );
		setData( { ...data, [ key ]: value } );
	};
	const setCoupon = ( key ) => ( value ) => {
		setSaved( false );
		setData( { ...data, coupon: { ...data.coupon, [ key ]: value } } );
	};

	const save = async () => {
		setSaving( true );
		setSaveError( null );
		try {
			setData(
				await post( '/settings', {
					redaction: data.redaction,
					retention_days: Number( data.retention_days ),
					approval_expiry_hours: Number( data.approval_expiry_hours ),
					coupon: {
						max_percent: Number( data.coupon.max_percent ),
						max_fixed: Number( data.coupon.max_fixed ),
						max_expiry_days: Number( data.coupon.max_expiry_days ),
						max_usage_limit: Number( data.coupon.max_usage_limit ),
						code_prefix: data.coupon.code_prefix,
					},
				} )
			);
			setSaved( true );
		} catch ( e ) {
			setSaveError( e );
		}
		setSaving( false );
	};

	return (
		<div className="sa-settings">
			<ErrorNotice error={ saveError } />
			{ saved && (
				<Notice status="success" onRemove={ () => setSaved( false ) }>
					{ __( 'Settings saved.', 'store-abilities' ) }
				</Notice>
			) }

			<Card>
				<CardHeader>
					<h2 className="sa-card-title">
						{ __( 'Privacy', 'store-abilities' ) }
					</h2>
				</CardHeader>
				<CardBody>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Redaction level', 'store-abilities' ) }
						value={ data.redaction }
						onChange={ set( 'redaction' ) }
						options={ [
							{
								label: __(
									'Strict: also shorten names and mask postcodes',
									'store-abilities'
								),
								value: 'strict',
							},
							{
								label: __(
									'Partial: mask emails, phones, addresses and IPs (recommended)',
									'store-abilities'
								),
								value: 'partial',
							},
							{
								label: __(
									'Off: send personal data to the AI client unmasked',
									'store-abilities'
								),
								value: 'off',
							},
						] }
						help={
							'off' === data.redaction
								? __(
										'Customer personal data will leave your site. Only use this if your AI provider is allowed to process it.',
										'store-abilities'
								  )
								: __(
										"Applies to every ability result, ours and WooCommerce's. The activity log is always masked.",
										'store-abilities'
								  )
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						label={ __(
							'Keep the activity log for (days)',
							'store-abilities'
						) }
						min={ 1 }
						max={ 365 }
						value={ data.retention_days }
						onChange={ set( 'retention_days' ) }
					/>
				</CardBody>
			</Card>

			<Card>
				<CardHeader>
					<h2 className="sa-card-title">
						{ __( 'Approvals', 'store-abilities' ) }
					</h2>
				</CardHeader>
				<CardBody>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						label={ __(
							'Requests expire after (hours)',
							'store-abilities'
						) }
						min={ 1 }
						max={ 168 }
						value={ data.approval_expiry_hours }
						onChange={ set( 'approval_expiry_hours' ) }
						help={ __(
							'Expired requests are closed and their drafts moved to the trash.',
							'store-abilities'
						) }
					/>
				</CardBody>
			</Card>

			<Card>
				<CardHeader>
					<h2 className="sa-card-title">
						{ __( 'Coupon guardrails', 'store-abilities' ) }
					</h2>
				</CardHeader>
				<CardBody className="sa-grid">
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						label={ __(
							'Maximum percentage discount',
							'store-abilities'
						) }
						min={ 1 }
						max={ 100 }
						value={ data.coupon.max_percent }
						onChange={ setCoupon( 'max_percent' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						label={ `${ __(
							'Maximum fixed discount',
							'store-abilities'
						) } (${ data.currency })` }
						min={ 0 }
						value={ data.coupon.max_fixed }
						onChange={ setCoupon( 'max_fixed' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						label={ __(
							'Latest expiry (days from today)',
							'store-abilities'
						) }
						min={ 1 }
						max={ 365 }
						value={ data.coupon.max_expiry_days }
						onChange={ setCoupon( 'max_expiry_days' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						__next40pxDefaultSize
						type="number"
						label={ __( 'Maximum total uses', 'store-abilities' ) }
						min={ 1 }
						value={ data.coupon.max_usage_limit }
						onChange={ setCoupon( 'max_usage_limit' ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Code prefix', 'store-abilities' ) }
						value={ data.coupon.code_prefix }
						onChange={ setCoupon( 'code_prefix' ) }
						help={ __(
							'Every AI-drafted coupon code starts with this, so you can spot them.',
							'store-abilities'
						) }
					/>
				</CardBody>
			</Card>

			<div>
				<Button
					variant="primary"
					onClick={ save }
					isBusy={ saving }
					disabled={ saving }
				>
					{ __( 'Save settings', 'store-abilities' ) }
				</Button>
			</div>
		</div>
	);
}

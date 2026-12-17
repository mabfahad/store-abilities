/**
 * Small metric card for the Overview screen.
 */
import { Card, CardBody } from '@wordpress/components';

export default function StatCard( { label, value, note, tone } ) {
	return (
		<Card className="sa-stat">
			<CardBody>
				<div className="sa-stat__label">{ label }</div>
				<div
					className={ `sa-stat__value ${ tone ? 'is-' + tone : '' }` }
				>
					{ value }
				</div>
				{ note && <div className="sa-stat__note">{ note }</div> }
			</CardBody>
		</Card>
	);
}

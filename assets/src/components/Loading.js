/**
 * Loading and error states shared by the screens.
 */
import { Notice, Spinner } from '@wordpress/components';

export function Loading() {
	return (
		<div className="sa-loading">
			<Spinner />
		</div>
	);
}

export function ErrorNotice( { error, onRetry } ) {
	if ( ! error ) {
		return null;
	}
	return (
		<Notice
			status="error"
			isDismissible={ false }
			actions={ onRetry ? [ { label: 'Retry', onClick: onRetry } ] : [] }
		>
			{ error.message || String( error ) }
		</Notice>
	);
}

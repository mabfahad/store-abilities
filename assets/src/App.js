/**
 * The AI Abilities admin app: five tabs plus the Connect wizard.
 */
import { TabPanel } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import Abilities from './screens/Abilities';
import Activity from './screens/Activity';
import Approvals from './screens/Approvals';
import Connect from './screens/Connect';
import Overview from './screens/Overview';
import Settings from './screens/Settings';

const config = window.storeAbilities || {};

export default function App() {
	const [ pending, setPending ] = useState( config.pending || 0 );
	const [ , setPaused ] = useState( !! config.paused );
	const [ connecting, setConnecting ] = useState( false );

	const tabs = [
		{ name: 'overview', title: __( 'Overview', 'store-abilities' ) },
		{ name: 'abilities', title: __( 'Abilities', 'store-abilities' ) },
		{ name: 'activity', title: __( 'Activity log', 'store-abilities' ) },
		{
			name: 'approvals',
			title: pending ? (
				<>
					{ __( 'Approvals', 'store-abilities' ) }{ ' ' }
					<span className="sa-badge">{ pending }</span>
				</>
			) : (
				__( 'Approvals', 'store-abilities' )
			),
		},
		{ name: 'settings', title: __( 'Settings', 'store-abilities' ) },
	];

	return (
		<div className="sa-app">
			<h1 className="wp-heading-inline">
				{ __( 'AI Abilities', 'store-abilities' ) }
			</h1>
			<TabPanel className="sa-tabs" tabs={ tabs }>
				{ ( tab ) => {
					switch ( tab.name ) {
						case 'overview':
							return (
								<Overview
									onConnect={ () => setConnecting( true ) }
									onPausedChange={ setPaused }
								/>
							);
						case 'abilities':
							return <Abilities />;
						case 'activity':
							return (
								<Activity
									abilities={ config.abilities || [] }
								/>
							);
						case 'approvals':
							return <Approvals onCountChange={ setPending } />;
						case 'settings':
							return <Settings />;
						default:
							return null;
					}
				} }
			</TabPanel>
			{ connecting && (
				<Connect onClose={ () => setConnecting( false ) } />
			) }
		</div>
	);
}

/**
 * Loads a REST resource with loading/error state and a reload function.
 */
import { useCallback, useEffect, useState } from '@wordpress/element';

export default function useResource( loader, deps = [] ) {
	const [ data, setData ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ loading, setLoading ] = useState( true );

	// eslint-disable-next-line react-hooks/exhaustive-deps
	const load = useCallback( loader, deps );

	const reload = useCallback( () => {
		setLoading( true );
		setError( null );
		return load()
			.then( ( result ) => {
				setData( result );
				return result;
			} )
			.catch( setError )
			.finally( () => setLoading( false ) );
	}, [ load ] );

	useEffect( () => {
		reload();
	}, [ reload ] );

	return { data, setData, error, loading, reload };
}

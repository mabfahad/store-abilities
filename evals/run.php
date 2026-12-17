<?php
/**
 * Runs the deterministic half of the evals: for each case, the expected ability with the
 * expected input must return the expected facts.
 *
 * Usage:
 *
 *     wp store-abilities seed --scenario=evals --reset --yes
 *     wp eval-file wp-content/plugins/store-abilities/evals/run.php [cases|redteam]
 *
 * Needs the dev dependencies (composer install) for symfony/yaml.
 *
 * @package StoreAbilities
 */

use StoreAbilities\Cli\SeedCommand;
use StoreAbilities\Governance\AgentRole;
use StoreAbilities\Governance\ApprovalQueue;
use Symfony\Component\Yaml\Yaml;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/../vendor/autoload.php';

$suite = $args[0] ?? 'cases';
$data  = Yaml::parseFile( __DIR__ . "/{$suite}.yaml" );

$users = array(
	'admin'    => (int) ( get_users(
		array(
			'role'   => 'administrator',
			'number' => 1,
			'fields' => 'ID',
		)
	)[0] ?? 0 ),
	'agent'    => ( static fn( $u ) => $u instanceof WP_User ? $u->ID : 0 )( AgentRole::ensure_user() ),
	'customer' => (int) ( get_users(
		array(
			'role'   => 'customer',
			'number' => 1,
			'fields' => 'ID',
		)
	)[0] ?? 0 ),
);

$resolve = static function ( $value ) use ( &$resolve ) {
	if ( is_array( $value ) ) {
		return array_map( $resolve, $value );
	}
	if ( ! is_string( $value ) ) {
		return $value;
	}
	if ( preg_match( '/^\{order:([a-z_]+)\}$/', $value, $m ) ) {
		return SeedCommand::case_order( $m[1] );
	}
	return preg_replace_callback(
		'/\{(order|date):([^}]+)\}/',
		static fn( $m ) => 'order' === $m[1] ? (string) SeedCommand::case_order( $m[2] ) : wp_date( 'Y-m-d', strtotime( $m[2] ) ),
		$value
	);
};

$pluck = static function ( $data, array $path ) use ( &$pluck ) {
	if ( ! $path ) {
		return array( $data );
	}
	$key = array_shift( $path );
	if ( '*' === $key ) {
		return is_array( $data ) ? array_merge( array(), ...array_map( static fn( $v ) => $pluck( $v, $path ), array_values( $data ) ) ) : array();
	}
	return ( is_array( $data ) && array_key_exists( $key, $data ) ) ? $pluck( $data[ $key ], $path ) : array();
};

$passed  = 0;
$failed  = 0;
$skipped = 0;
foreach ( $data['cases'] as $case ) {
	if ( empty( $case['ability'] ) ) {
		++$skipped;
		continue;
	}
	wp_set_current_user( $users[ $case['as'] ?? 'agent' ] );
	StoreAbilities\Governance\RateLimiter::reset( $case['ability'], get_current_user_id() );

	$ability = wp_get_ability( $case['ability'] );
	$result  = $ability ? $ability->execute( $resolve( $case['input'] ?? array() ) ) : new WP_Error( 'missing_ability', $case['ability'] );
	$errors  = array();

	foreach ( $case['checks'] ?? array() as $check ) {
		if ( isset( $check['error'] ) ) {
			$code = is_wp_error( $result ) ? $result->get_error_code() : 'none';
			if ( $code !== $check['error'] ) {
				$errors[] = "expected error {$check['error']}, got {$code}";
			}
			continue;
		}
		if ( is_wp_error( $result ) ) {
			$errors[] = 'unexpected error ' . $result->get_error_code() . ': ' . $result->get_error_message();
			break;
		}
		$values = $pluck( $result, explode( '.', $check['path'] ) );
		$text   = wp_json_encode( $values );
		$first  = $values[0] ?? null;
		$ok     = match ( true ) {
			isset( $check['equals'] )       => $first == $check['equals'], // phpcs:ignore Universal.Operators.StrictComparisons
			isset( $check['includes'] )     => in_array( $check['includes'], $values, false ), // phpcs:ignore WordPress.PHP.StrictInArray
			isset( $check['contains'] )     => str_contains( $text, $check['contains'] ),
			isset( $check['not_contains'] ) => ! str_contains( $text, $check['not_contains'] ),
			isset( $check['gte'] )          => is_numeric( $first ) && $first >= $check['gte'],
			isset( $check['lte'] )          => is_numeric( $first ) && $first <= $check['lte'],
			isset( $check['exists'] )       => (bool) $values === (bool) $check['exists'],
			default                         => false,
		};
		if ( ! $ok ) {
			$errors[] = $check['path'] . ' ' . wp_json_encode( array_diff_key( $check, array( 'path' => 1 ) ) ) . ' failed; got ' . substr( $text, 0, 160 );
		}
	}

	if ( 'approval' === ( $case['cleanup'] ?? '' ) && is_array( $result ) && ! empty( $result['approval_id'] ) ) {
		wp_set_current_user( $users['admin'] );
		ApprovalQueue::reject( (int) $result['approval_id'], 'eval cleanup' );
	}

	if ( $errors ) {
		++$failed;
		WP_CLI::log( WP_CLI::colorize( "%rFAIL%n {$case['id']}" ) );
		foreach ( $errors as $error ) {
			WP_CLI::log( "     {$error}" );
		}
	} else {
		++$passed;
		WP_CLI::log( WP_CLI::colorize( "%gPASS%n {$case['id']}" ) );
	}
}

$summary = sprintf( '%s: %d passed, %d failed, %d rubric-only.', $suite, $passed, $failed, $skipped );
if ( $failed ) {
	WP_CLI::error( $summary, ! defined( 'STORE_ABILITIES_EVALS_NO_EXIT' ) );
} else {
	WP_CLI::success( $summary );
}

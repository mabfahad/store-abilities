<?php
/**
 * REST endpoints for the admin screens.
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Rest;

use StoreAbilities\Admin\Stats;
use StoreAbilities\Governance\AgentRole;
use StoreAbilities\Governance\ApprovalQueue;
use StoreAbilities\Governance\Gate;
use StoreAbilities\Installer;
use StoreAbilities\Settings;
use WP_Application_Passwords;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * `store-abilities/v1` routes. Every route needs `manage_woocommerce` and, from the
 * browser, the standard `wp_rest` nonce (handled by core's cookie authentication).
 * The agent user can never reach them.
 */
final class Controller {

	public const NAMESPACE = 'store-abilities/v1';

	/**
	 * Hooks in.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Permission for every route.
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_woocommerce' ) && ! AgentRole::is_agent( get_current_user_id() );
	}

	/**
	 * Registers routes.
	 */
	public static function register_routes(): void {
		$routes = array(
			'/overview'                       => array( 'GET', 'overview' ),
			'/abilities'                      => array( 'GET', 'abilities' ),
			'/activity'                       => array( 'GET', 'activity' ),
			'/approvals'                      => array( 'GET', 'approvals' ),
			'/settings'                       => array( 'GET', 'get_settings' ),
			'/connect'                        => array( 'GET', 'connect_status' ),
		);
		foreach ( $routes as $route => $def ) {
			register_rest_route(
				self::NAMESPACE,
				$route,
				array(
					'methods'             => $def[0],
					'callback'            => array( self::class, $def[1] ),
					'permission_callback' => array( self::class, 'can_manage' ),
				)
			);
		}

		register_rest_route(
			self::NAMESPACE,
			'/abilities',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'update_ability' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'name'       => array(
						'type'     => 'string',
						'required' => true,
					),
					'enabled'    => array( 'type' => 'boolean' ),
					'rate_limit' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'maximum' => 10000,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/activity/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'activity_item' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/approvals/(?P<id>\d+)/(?P<decision>approve|reject)',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'decide' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'note' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'update_settings' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/pause',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'pause' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'paused' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/connect/password',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'create_password' ),
					'permission_callback' => array( self::class, 'can_manage' ),
					'args'                => array(
						'client' => array(
							'type'    => 'string',
							'default' => 'AI client',
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/connect/password/(?P<uuid>[a-f0-9-]{36})',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'revoke_password' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/connect/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'server_test' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
	}

	/**
	 * Overview screen data.
	 */
	public static function overview(): WP_REST_Response {
		$now       = time();
		$today_utc = ( new \DateTimeImmutable( 'today', wp_timezone() ) )->getTimestamp(); // Midnight, store time.
		$agent     = AgentRole::agent_user();
		$last      = Stats::last_call( $agent ? $agent->ID : 0 ) ?? Stats::last_call();
		$per       = Stats::per_ability( $now - 7 * DAY_IN_SECONDS );
		$top       = array();
		foreach ( array_slice( $per, 0, 8, true ) as $name => $row ) {
			$top[] = array_merge( array( 'ability' => $name ), $row );
		}
		$pending = ApprovalQueue::list( ApprovalQueue::PENDING, 1000 );
		$oldest  = $pending ? min( array_map( static fn( $a ) => strtotime( $a['created_at'] . ' UTC' ), $pending ) ) : null;

		return rest_ensure_response(
			array(
				'paused'     => (bool) Settings::get( 'paused' ),
				'agent'      => $agent ? array(
					'id'    => $agent->ID,
					'login' => $agent->user_login,
				) : null,
				'last_call'  => $last ? array(
					'at'      => mysql_to_rfc3339( (string) $last['created_at'] . ' UTC' ) ?: $last['created_at'],
					'ts'      => strtotime( $last['created_at'] . ' UTC' ),
					'ability' => $last['ability'],
					'client'  => $last['client_info'],
					'user'    => (int) $last['user_id'] ? (string) get_userdata( (int) $last['user_id'] )->user_login : '',
				) : null,
				'today'      => Stats::counts( $today_utc, $now + 1 ),
				'yesterday'  => Stats::counts( $today_utc - DAY_IN_SECONDS, $today_utc ),
				'denials'    => Stats::denial_reasons( $today_utc ),
				'pending'    => array(
					'count'     => count( $pending ),
					'oldest_ts' => $oldest,
				),
				'p95_ms'     => Stats::p95_ms( $now - DAY_IN_SECONDS ),
				'top'        => $top,
				'now'        => $now,
			)
		);
	}

	/**
	 * Every managed ability with its configuration and 7-day call count.
	 */
	public static function abilities(): WP_REST_Response {
		$calls = Stats::per_ability( time() - 7 * DAY_IN_SECONDS );
		$out   = array();
		foreach ( wp_get_abilities() as $ability ) {
			$name = $ability->get_name();
			if ( ! Gate::manages( $name ) ) {
				continue;
			}
			$annotations = (array) ( $ability->get_meta()['annotations'] ?? array() );
			$config      = Settings::ability( $name, $annotations );
			$readonly    = ! empty( $annotations['readonly'] );
			$out[]       = array(
				'name'        => $name,
				'label'       => $ability->get_label(),
				'description' => $ability->get_description(),
				'source'      => Gate::source( $name ),
				'type'        => $readonly ? 'read' : 'write',
				'destructive' => ! $readonly && ( $annotations['destructive'] ?? true ) !== false,
				'enabled'     => $config['enabled'],
				'rate_limit'  => $config['rate_limit'],
				'approval'    => $config['approval'],
				'calls_7d'    => $calls[ $name ]['calls'] ?? 0,
			);
		}
		usort( $out, static fn( $a, $b ) => array( $a['source'], $a['name'] ) <=> array( $b['source'], $b['name'] ) );
		return rest_ensure_response( $out );
	}

	/**
	 * Switches an ability on/off or changes its rate limit.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_ability( WP_REST_Request $request ) {
		$name = (string) $request['name'];
		if ( ! Gate::manages( $name ) || ! wp_get_ability( $name ) ) {
			return new WP_Error( 'store_abilities_unknown_ability', 'Unknown ability.', array( 'status' => 404 ) );
		}
		$change = array();
		if ( null !== $request['enabled'] ) {
			$change['enabled'] = (bool) $request['enabled'];
		}
		if ( null !== $request['rate_limit'] ) {
			$change['rate_limit'] = (int) $request['rate_limit'];
		}
		Settings::update( array( 'abilities' => array( $name => $change ) ) );
		return self::abilities();
	}

	/**
	 * Activity log, filtered and paged.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function activity( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;
		$table    = Installer::audit_table();
		$per_page = max( 1, min( 1000, (int) ( $request['per_page'] ?? 50 ) ) );
		$page     = max( 1, (int) ( $request['page'] ?? 1 ) );
		$hours    = max( 1, min( 24 * 365, (int) ( $request['hours'] ?? 24 ) ) );
		$where    = array( $wpdb->prepare( 'created_at >= %s', gmdate( 'Y-m-d H:i:s', time() - $hours * HOUR_IN_SECONDS ) ) );
		$status   = (string) ( $request['status'] ?? '' );
		if ( in_array( $status, array( 'ok', 'denied', 'error', 'pending' ), true ) ) {
			$where[] = $wpdb->prepare( 'status = %s', $status );
		}
		$ability = (string) ( $request['ability'] ?? '' );
		if ( '' !== $ability ) {
			$where[] = $wpdb->prepare( 'ability = %s', $ability );
		}
		$sql_where = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fragments prepared above.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$sql_where}" );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, created_at, user_id, ability, source, status, input_json, result_summary, duration_ms, client_info FROM {$table} WHERE {$sql_where} ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ),
			ARRAY_A
		);
		// phpcs:enable

		$users = array();
		$rows  = (array) $rows;
		foreach ( $rows as &$row ) {
			$uid = (int) $row['user_id'];
			if ( $uid && ! isset( $users[ $uid ] ) ) {
				$user          = get_userdata( $uid );
				$users[ $uid ] = $user ? $user->user_login : '#' . $uid;
			}
			$row['id']          = (int) $row['id'];
			$row['duration_ms'] = (int) $row['duration_ms'];
			$row['user']        = $uid ? $users[ $uid ] : '';
			$row['ts']          = strtotime( $row['created_at'] . ' UTC' );
		}
		unset( $row );

		$response = rest_ensure_response( $rows );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $total / $per_page ) ) );
		return $response;
	}

	/**
	 * One activity row.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function activity_item( WP_REST_Request $request ) {
		global $wpdb;
		$table = Installer::audit_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $request['id'] ), ARRAY_A );
		if ( ! $row ) {
			return new WP_Error( 'store_abilities_not_found', 'Not found.', array( 'status' => 404 ) );
		}
		unset( $row['ip_hash'] );
		return rest_ensure_response( $row );
	}

	/**
	 * Approval requests.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function approvals( WP_REST_Request $request ): WP_REST_Response {
		$status = (string) ( $request['status'] ?? 'pending' );
		$status = in_array( $status, array( 'pending', 'approved', 'rejected', 'expired', 'all' ), true ) ? $status : 'pending';
		$items  = ApprovalQueue::list( 'all' === $status ? '' : $status, 100 );
		foreach ( $items as &$item ) {
			$user                    = $item['requested_by'] ? get_userdata( $item['requested_by'] ) : null;
			$item['requested_login'] = $user ? $user->user_login : '';
			$item['created_ts']      = strtotime( $item['created_at'] . ' UTC' );
			$item['expires_ts']      = strtotime( $item['expires_at'] . ' UTC' );
			$item['edit_url']        = $item['object_id'] ? get_edit_post_link( $item['object_id'], 'raw' ) : '';
			unset( $item['payload'] );
		}
		unset( $item );
		return rest_ensure_response( $items );
	}

	/**
	 * Approves or rejects a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function decide( WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$note = (string) $request['note'];
		$out  = 'approve' === $request['decision'] ? ApprovalQueue::approve( $id, $note ) : ApprovalQueue::reject( $id, $note );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		return rest_ensure_response(
			array(
				'approval' => ApprovalQueue::get( $id ),
				'result'   => true === $out ? null : $out,
			)
		);
	}

	/**
	 * Settings.
	 */
	public static function get_settings(): WP_REST_Response {
		$settings = Settings::all();
		unset( $settings['abilities'] );
		$settings['currency'] = get_woocommerce_currency();
		return rest_ensure_response( $settings );
	}

	/**
	 * Updates settings (the Abilities screen handles per-ability values).
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function update_settings( WP_REST_Request $request ): WP_REST_Response {
		$body    = (array) $request->get_json_params();
		$allowed = array_intersect_key( $body, array_flip( array( 'redaction', 'retention_days', 'approval_expiry_hours', 'coupon' ) ) );
		Settings::update( $allowed );
		return self::get_settings();
	}

	/**
	 * Global kill switch.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function pause( WP_REST_Request $request ): WP_REST_Response {
		Settings::update( array( 'paused' => (bool) $request['paused'] ) );
		return rest_ensure_response( array( 'paused' => (bool) Settings::get( 'paused' ) ) );
	}

	/**
	 * Connect wizard status: agent user, its application passwords, MCP adapter, first call.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function connect_status( WP_REST_Request $request ): WP_REST_Response {
		$agent     = AgentRole::agent_user();
		$since     = (int) ( $request['since'] ?? 0 );
		$last      = $agent ? Stats::last_call( $agent->ID ) : null;
		$passwords = array();
		if ( $agent && class_exists( WP_Application_Passwords::class ) ) {
			foreach ( WP_Application_Passwords::get_user_application_passwords( $agent->ID ) as $item ) {
				$passwords[] = array(
					'uuid'      => $item['uuid'],
					'name'      => $item['name'],
					'created'   => (int) $item['created'],
					'last_used' => $item['last_used'] ? (int) $item['last_used'] : null,
				);
			}
		}
		$last_ts = $last ? (int) strtotime( $last['created_at'] . ' UTC' ) : 0;

		return rest_ensure_response(
			array(
				'agent'                 => $agent ? array(
					'id'    => $agent->ID,
					'login' => $agent->user_login,
				) : null,
				'passwords'             => $passwords,
				'app_passwords_enabled' => function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available(),
				'mcp_adapter'           => self::mcp_adapter_active(),
				'endpoint'              => rest_url( 'mcp/mcp-adapter-default-server' ),
				'dedicated_endpoint'    => \StoreAbilities\Mcp\Server::url(),
				'site_name'             => sanitize_title( get_bloginfo( 'name' ) ) ?: 'my-store',
				'first_call'            => $last && $last_ts >= $since ? array(
					'ts'      => $last_ts,
					'ability' => $last['ability'],
					'client'  => $last['client_info'],
				) : null,
			)
		);
	}

	/**
	 * Creates the agent user if needed and a new application password for it.
	 * The plain password is returned once and never stored.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_password( WP_REST_Request $request ) {
		if ( ! function_exists( 'wp_is_application_passwords_available' ) || ! wp_is_application_passwords_available() ) {
			return new WP_Error( 'store_abilities_app_passwords_unavailable', 'Application passwords are not available. WordPress only allows them over HTTPS, or when WP_ENVIRONMENT_TYPE is "local".', array( 'status' => 400 ) );
		}
		$agent = AgentRole::ensure_user();
		if ( is_wp_error( $agent ) ) {
			return $agent;
		}
		$client  = sanitize_text_field( (string) $request['client'] ) ?: 'AI client';
		$created = WP_Application_Passwords::create_new_application_password(
			$agent->ID,
			array( 'name' => sprintf( 'Store Abilities: %s (%s)', $client, wp_date( 'Y-m-d' ) ) )
		);
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		return rest_ensure_response(
			array(
				'username' => $agent->user_login,
				'password' => WP_Application_Passwords::chunk_password( $created[0] ),
				'uuid'     => $created[1]['uuid'],
				'endpoint' => rest_url( 'mcp/mcp-adapter-default-server' ),
			)
		);
	}

	/**
	 * Revokes one of the agent's application passwords.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function revoke_password( WP_REST_Request $request ) {
		$agent = AgentRole::agent_user();
		if ( ! $agent ) {
			return new WP_Error( 'store_abilities_no_agent', 'There is no agent user.', array( 'status' => 404 ) );
		}
		$deleted = WP_Application_Passwords::delete_application_password( $agent->ID, (string) $request['uuid'] );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		return rest_ensure_response( array( 'revoked' => true ) );
	}

	/**
	 * Runs store-health as the agent user, to prove the agent's permissions work end to end.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function server_test() {
		$agent = AgentRole::ensure_user();
		if ( is_wp_error( $agent ) ) {
			return $agent;
		}
		$admin = get_current_user_id();
		wp_set_current_user( $agent->ID );
		try {
			$ability = wp_get_ability( 'store-abilities/store-health' );
			$result  = $ability ? $ability->execute() : new WP_Error( 'store_abilities_missing', 'Ability not registered.' );
		} finally {
			wp_set_current_user( $admin );
		}
		if ( is_wp_error( $result ) ) {
			return rest_ensure_response(
				array(
					'ok'      => false,
					'message' => $result->get_error_message(),
				)
			);
		}
		return rest_ensure_response(
			array(
				'ok'      => true,
				'message' => (string) $result['summary'],
			)
		);
	}

	/**
	 * Whether the WordPress MCP Adapter is active.
	 */
	public static function mcp_adapter_active(): bool {
		return class_exists( 'WP\\MCP\\Core\\McpAdapter' ) || class_exists( 'WP\\MCP\\Plugin' ) || defined( 'WP_MCP_VERSION' );
	}
}

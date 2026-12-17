<?php
/**
 * Reads WooCommerce logs (file and database handlers).
 *
 * @package StoreAbilities
 */

declare( strict_types=1 );

namespace StoreAbilities\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only access to WC_Logger output.
 *
 * Supports the default file handler (WooCommerce 8.6+ file names:
 * `{source}-{Y-m-d}-{hash}.log`) and the database handler (`{prefix}woocommerce_log`).
 */
final class LogReader {

	/** Bytes read from the end of each log file. Keeps large logs cheap. */
	private const TAIL_BYTES = 2097152;

	/** DB handler level numbers (WC_Log_Levels). */
	private const DB_LEVELS = array(
		800 => 'EMERGENCY',
		700 => 'ALERT',
		600 => 'CRITICAL',
		500 => 'ERROR',
		400 => 'WARNING',
		300 => 'NOTICE',
		200 => 'INFO',
		100 => 'DEBUG',
	);

	/**
	 * Whether logs go to the database handler.
	 */
	public static function uses_db(): bool {
		$handler = defined( 'WC_LOG_HANDLER' ) ? (string) WC_LOG_HANDLER : (string) get_option( 'woocommerce_logs_default_handler', '' );
		return false !== stripos( $handler, 'LogHandlerDB' ) || false !== stripos( $handler, 'WC_Log_Handler_DB' );
	}

	/**
	 * Log entries of one source since a timestamp, oldest first.
	 *
	 * @param string        $source Source name, e.g. `fatal-errors` or `woocommerce-gateway-stripe`.
	 * @param int           $since  Unix timestamp.
	 * @param callable|null $filter Optional fn( array $entry ): bool.
	 * @param int           $max    Maximum entries returned (newest kept).
	 * @return array<int, array{at:string, ts:int, level:string, message:string, source:string, ref:string}>
	 */
	public static function entries( string $source, int $since, ?callable $filter = null, int $max = 200 ): array {
		$entries = self::uses_db() ? self::db_entries( $source, $since ) : self::file_entries( $source, $since );
		if ( $filter ) {
			$entries = array_values( array_filter( $entries, $filter ) );
		}
		return array_slice( $entries, -$max );
	}

	/**
	 * Sources that have log entries since a timestamp.
	 *
	 * @param int $since Unix timestamp.
	 * @return string[]
	 */
	public static function sources( int $since ): array {
		global $wpdb;
		if ( self::uses_db() ) {
			return array_map(
				'strval',
				(array) $wpdb->get_col(
					$wpdb->prepare( "SELECT DISTINCT source FROM {$wpdb->prefix}woocommerce_log WHERE timestamp >= %s", gmdate( 'Y-m-d H:i:s', $since ) )
				)
			);
		}
		$sources = array();
		foreach ( self::files() as $file ) {
			if ( $file['date'] >= gmdate( 'Y-m-d', $since ) ) {
				$sources[ $file['source'] ] = true;
			}
		}
		return array_keys( $sources );
	}

	/**
	 * Log files with source and date parsed from the name.
	 *
	 * @return array<int, array{path:string, source:string, date:string}>
	 */
	private static function files(): array {
		$dir = defined( 'WC_LOG_DIR' ) ? (string) WC_LOG_DIR : '';
		if ( ! $dir || ! is_dir( $dir ) ) {
			return array();
		}
		$out = array();
		foreach ( (array) glob( trailingslashit( $dir ) . '*.log' ) as $path ) {
			if ( preg_match( '/^(.+)-(\d{4}-\d{2}-\d{2})-[a-f0-9]+\.log$/', basename( (string) $path ), $m ) ) {
				$out[] = array(
					'path'   => (string) $path,
					'source' => $m[1],
					'date'   => $m[2],
				);
			}
		}
		usort( $out, static fn( $a, $b ) => strcmp( $a['date'], $b['date'] ) );
		return $out;
	}

	/**
	 * Entries from log files.
	 *
	 * @param string $source Source.
	 * @param int    $since  Unix timestamp.
	 * @return array<int, array<string, mixed>>
	 */
	private static function file_entries( string $source, int $since ): array {
		$entries  = array();
		$min_date = gmdate( 'Y-m-d', $since );
		foreach ( self::files() as $file ) {
			if ( $file['source'] !== $source || $file['date'] < $min_date ) {
				continue;
			}
			$line_no = 0;
			foreach ( self::parse( self::tail( $file['path'] ) ) as $entry ) {
				++$line_no;
				if ( $entry['ts'] < $since ) {
					continue;
				}
				$entry['source'] = $source;
				$entry['ref']    = sprintf( 'wc_log:%s %s #%d', $source, $file['date'], $line_no );
				$entries[]       = $entry;
			}
		}
		return $entries;
	}

	/**
	 * Reads the end of a file.
	 *
	 * @param string $path File path.
	 */
	private static function tail( string $path ): string {
		$size = (int) filesize( $path );
		$fh   = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $fh ) {
			return '';
		}
		if ( $size > self::TAIL_BYTES ) {
			fseek( $fh, -self::TAIL_BYTES, SEEK_END );
		}
		$data = (string) stream_get_contents( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $data;
	}

	/**
	 * Splits raw log text into entries. A new entry starts with an ISO 8601 timestamp
	 * and a level; other lines continue the previous entry.
	 *
	 * @param string $raw Raw text.
	 * @return array<int, array{at:string, ts:int, level:string, message:string}>
	 */
	public static function parse( string $raw ): array {
		$entries = array();
		$current = null;
		foreach ( preg_split( '/\r\n|\n/', $raw ) ?: array() as $line ) {
			if ( preg_match( '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:[+-]\d{2}:\d{2}|Z)?)\s+([A-Z]+)\s?(.*)$/', $line, $m ) ) {
				if ( $current ) {
					$entries[] = $current;
				}
				$ts      = (int) strtotime( $m[1] );
				$current = array(
					'at'      => gmdate( 'Y-m-d H:i:s', $ts ),
					'ts'      => $ts,
					'level'   => $m[2],
					'message' => $m[3],
				);
			} elseif ( $current && '' !== trim( $line ) ) {
				$current['message'] .= "\n" . $line;
			}
		}
		if ( $current ) {
			$entries[] = $current;
		}
		foreach ( $entries as &$entry ) {
			$entry['message'] = trim( $entry['message'] );
		}
		return $entries;
	}

	/**
	 * Entries from the database handler.
	 *
	 * @param string $source Source.
	 * @param int    $since  Unix timestamp.
	 * @return array<int, array<string, mixed>>
	 */
	private static function db_entries( string $source, int $since ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT log_id, timestamp, level, message FROM {$wpdb->prefix}woocommerce_log
				WHERE source = %s AND timestamp >= %s ORDER BY log_id ASC LIMIT 2000",
				$source,
				gmdate( 'Y-m-d H:i:s', $since )
			)
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$ts    = (int) strtotime( $row->timestamp . ' UTC' );
			$out[] = array(
				'at'      => gmdate( 'Y-m-d H:i:s', $ts ),
				'ts'      => $ts,
				'level'   => self::DB_LEVELS[ (int) $row->level ] ?? 'INFO',
				'message' => (string) $row->message,
				'source'  => $source,
				'ref'     => sprintf( 'wc_log:%s #%d', $source, (int) $row->log_id ),
			);
		}
		return $out;
	}
}

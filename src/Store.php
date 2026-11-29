<?php
namespace TLDers\Uptime;

defined( 'ABSPATH' ) || exit;

/**
 * Check results table and statistics.
 */
final class Store {

	private const DB_VERSION = '1';

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'tlders_uptime';
	}

	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				monitor_id bigint(20) unsigned NOT NULL,
				checked_at datetime NOT NULL,
				ok tinyint(1) NOT NULL DEFAULT 0,
				code smallint(5) unsigned NOT NULL DEFAULT 0,
				ms int(10) unsigned NOT NULL DEFAULT 0,
				error varchar(191) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY monitor_time (monitor_id, checked_at)
			) {$wpdb->get_charset_collate()};"
		);
		update_option( 'tlders_uptime_db', self::DB_VERSION );
	}

	public static function maybe_upgrade(): void {
		if ( get_option( 'tlders_uptime_db' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function record( int $monitor_id, bool $ok, int $code, int $ms, string $error, ?int $time = null ): void {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'monitor_id' => $monitor_id,
				'checked_at' => gmdate( 'Y-m-d H:i:s', $time ?? time() ),
				'ok'         => $ok ? 1 : 0,
				'code'       => max( 0, min( 65535, $code ) ),
				'ms'         => max( 0, $ms ),
				'error'      => mb_substr( $error, 0, 190 ),
			),
			array( '%d', '%s', '%d', '%d', '%d', '%s' )
		);
	}

	private static function since( int $seconds ): string {
		return gmdate( 'Y-m-d H:i:s', time() - $seconds );
	}

	/** Uptime percentage (0–100, 2 decimals) since N seconds ago; null without data. */
	public static function uptime( int $monitor_id, int $seconds ): ?float {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(ok) AS up, COUNT(*) AS total FROM {$table} WHERE monitor_id = %d AND checked_at >= %s", $monitor_id, self::since( $seconds ) ) ); // phpcs:ignore
		return $row && (int) $row->total > 0 ? round( (int) $row->up / (int) $row->total * 100, 2 ) : null;
	}

	public static function avg_ms( int $monitor_id, int $seconds ): ?int {
		global $wpdb;
		$table = self::table();
		$v     = $wpdb->get_var( $wpdb->prepare( "SELECT AVG(ms) FROM {$table} WHERE monitor_id = %d AND ok = 1 AND checked_at >= %s", $monitor_id, self::since( $seconds ) ) ); // phpcs:ignore
		return null === $v ? null : (int) round( (float) $v );
	}

	/** @return array<string, float> Y-m-d => uptime % for each day with data (UTC days). */
	public static function daily( int $monitor_id, int $days ): array {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT SUBSTR(checked_at, 1, 10) AS d, SUM(ok) AS up, COUNT(*) AS total FROM {$table} WHERE monitor_id = %d AND checked_at >= %s GROUP BY d", $monitor_id, gmdate( 'Y-m-d 00:00:00', time() - ( $days - 1 ) * DAY_IN_SECONDS ) ) ); // phpcs:ignore
		$out   = array();
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r->d ] = round( (int) $r->up / max( 1, (int) $r->total ) * 100, 2 );
		}
		return $out;
	}

	/** Response times of the most recent successful checks, oldest first. */
	public static function recent_ms( int $monitor_id, int $limit = 48 ): array {
		global $wpdb;
		$table = self::table();
		$ms    = $wpdb->get_col( $wpdb->prepare( "SELECT ms FROM {$table} WHERE monitor_id = %d AND ok = 1 ORDER BY checked_at DESC LIMIT %d", $monitor_id, $limit ) ); // phpcs:ignore
		return array_reverse( array_map( 'intval', $ms ) );
	}

	public static function purge( int $days ): void {
		global $wpdb;
		$table = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE checked_at < %s", self::since( $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore
	}

	public static function delete_monitor( int $monitor_id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'monitor_id' => $monitor_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}

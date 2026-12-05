<?php
namespace TLDers\Uptime;

use WpOrg\Requests\Requests;

defined( 'ABSPATH' ) || exit;

/**
 * Runs HTTP checks in parallel and decides up/down. Checks are HEAD requests: only the status code and the
 * response time count, and page content is never downloaded or examined.
 */
final class Checker {

	/**
	 * @param array $monitors id => [ url, expect, timeout ]
	 * @return array id => [ ok, code, ms, error ]
	 */
	public static function run( array $monitors ): array {
		if ( ! $monitors ) {
			return array();
		}
		$requests = array();
		foreach ( $monitors as $id => $m ) {
			$requests[ $id ] = array(
				'url'     => $m['url'],
				'type'    => Requests::HEAD,
				'headers' => array( 'Cache-Control' => 'no-cache' ),
				'options' => array( 'timeout' => max( 2, min( 30, (int) $m['timeout'] ) ), 'connect_timeout' => max( 2, min( 30, (int) $m['timeout'] ) ) ),
			);
		}

		$start = microtime( true );
		$done  = array();
		$responses = Requests::request_multiple(
			$requests,
			array(
				'useragent'  => 'TLDers Uptime Monitor (+' . home_url( '/' ) . ')',
				'verify'     => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
				'redirects'  => 5,
				'follow_redirects' => true,
				'complete'   => static function ( $response, $id ) use ( $start, &$done ) {
					$done[ $id ] = (int) round( ( microtime( true ) - $start ) * 1000 );
				},
			)
		);

		$out = array();
		foreach ( $monitors as $id => $m ) {
			$r  = $responses[ $id ] ?? null;
			$ms = $done[ $id ] ?? 0;
			if ( ! is_object( $r ) || ! property_exists( $r, 'status_code' ) || empty( $r->status_code ) ) {
				$msg        = is_object( $r ) && method_exists( $r, 'getMessage' ) ? $r->getMessage() : __( 'No response', 'tlders-uptime-monitor' );
				$out[ $id ] = array( 'ok' => false, 'code' => 0, 'ms' => $ms, 'error' => self::short_error( (string) $msg ) );
				continue;
			}
			$out[ $id ] = self::evaluate( (int) $r->status_code, $m, $ms );
		}
		return $out;
	}

	/** Decide whether a response counts as up. */
	public static function evaluate( int $code, array $m, int $ms ): array {
		if ( ! self::code_ok( $code, (string) $m['expect'] ) ) {
			/* translators: %d HTTP status */
			return array( 'ok' => false, 'code' => $code, 'ms' => $ms, 'error' => sprintf( __( 'Unexpected HTTP %d', 'tlders-uptime-monitor' ), $code ) );
		}
		return array( 'ok' => true, 'code' => $code, 'ms' => $ms, 'error' => '' );
	}

	/** "200-399" (default), "200", "200,301" or "200-299,401". */
	public static function code_ok( int $code, string $expect ): bool {
		$expect = trim( $expect ) ?: '200-399';
		foreach ( explode( ',', $expect ) as $part ) {
			$part = trim( $part );
			if ( preg_match( '/^(\d{3})\s*-\s*(\d{3})$/', $part, $m ) && $code >= (int) $m[1] && $code <= (int) $m[2] ) {
				return true;
			}
			if ( ctype_digit( $part ) && (int) $part === $code ) {
				return true;
			}
		}
		return false;
	}

	private static function short_error( string $msg ): string {
		if ( preg_match( '/timed out|timeout/i', $msg ) ) {
			return __( 'Timed out', 'tlders-uptime-monitor' );
		}
		if ( preg_match( '/resolve host|getaddrinfo|Could not resolve/i', $msg ) ) {
			return __( 'DNS lookup failed', 'tlders-uptime-monitor' );
		}
		if ( preg_match( '/SSL|certificate/i', $msg ) ) {
			return __( 'SSL/TLS error', 'tlders-uptime-monitor' );
		}
		if ( preg_match( '/refused|connect/i', $msg ) ) {
			return __( 'Connection failed', 'tlders-uptime-monitor' );
		}
		return mb_substr( wp_strip_all_tags( $msg ), 0, 150 );
	}
}

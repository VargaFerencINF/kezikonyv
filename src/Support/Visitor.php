<?php
/**
 * Anonymous visitor helpers of the public REST routes.
 *
 * @package Flexium\Docs
 */

declare( strict_types = 1 );

namespace Flexium\Docs\Support;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Visitor hash, rate limits and the nonce check shared by the feedback and
 * search routes. No raw IP or user agent is ever stored.
 *
 * Rate limits count per IP address (a changed user agent does not reset
 * them) and, for the routes that send mail or write rows, also site-wide.
 * The nonce is not printed into the page HTML (cached pages would carry an
 * expired one): the scripts fetch it from GET /token when they first need it.
 */
final class Visitor {

	public const NONCE_ACTION = 'fx_docs_feedback';

	/**
	 * Salted hash of the visitor (IP + user agent).
	 */
	public static function hash(): string {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		return hash_hmac( 'sha256', self::ip() . '|' . $ua, wp_salt( 'nonce' ) );
	}

	/**
	 * Salted hash of the IP address alone (rate limits).
	 */
	public static function ip_hash(): string {
		$ip = self::ip();
		// IPv6: one subscriber usually holds a whole /64, count it as one visitor.
		if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = (string) inet_pton( $ip );
			$ip     = (string) inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
		}

		return hash_hmac( 'sha256', 'ip|' . $ip, wp_salt( 'nonce' ) );
	}

	/**
	 * Visitor IP: REMOTE_ADDR (validated), filterable for a trusted proxy.
	 */
	private static function ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip = false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';

		/**
		 * Filters the visitor IP used for vote dedupe and rate limits (e.g. to
		 * read a trusted proxy header).
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		return (string) apply_filters( 'fx_docs_visitor_ip', $ip );
	}

	/**
	 * Counts a request; returns an error over the limit (per 10 minutes).
	 *
	 * @param string $action  Bucket: vote, message, help, search, search_log.
	 * @param int    $limit   Default limit.
	 * @param string $visitor Visitor hash ('' = current visitor).
	 */
	public static function rate_limited( string $action, int $limit, string $visitor = '' ): ?WP_Error {
		/**
		 * Filters the per-visitor request limit of a public route (per 10 minutes).
		 * 0 turns the limit off.
		 *
		 * @param int    $limit  Limit.
		 * @param string $action vote, message, help, search or search_log.
		 */
		$limit = (int) apply_filters( 'fx_docs_rate_limit', $limit, $action );
		if ( $limit <= 0 ) {
			return null;
		}

		$visitor = '' !== $visitor ? $visitor : self::ip_hash();
		// Fixed 10-minute windows: the window number is part of the key, so
		// the count starts again in every window (set_transient() renews the
		// expiry on each write, a sliding key would never run out while
		// requests keep coming).
		$window = (int) floor( time() / ( 10 * MINUTE_IN_SECONDS ) );
		$key    = 'fx_docs_rl_' . $action . '_' . $window . '_' . substr( $visitor, 0, 24 );
		$count  = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error( 'fx_docs_rate_limited', __( 'Too many requests. Please try again a little later.', 'flexium-docs' ), array( 'status' => 429 ) );
		}

		set_transient( $key, $count + 1, 11 * MINUTE_IN_SECONDS );

		return null;
	}

	/**
	 * Site-wide limit of a public route per hour (all visitors together), so
	 * many addresses cannot flood the mailbox or the tables either.
	 *
	 * @param string $action Bucket: help, message, vote, search_log.
	 * @param int    $limit  Default limit per hour.
	 */
	public static function global_limited( string $action, int $limit ): ?WP_Error {
		/**
		 * Filters the site-wide hourly limit of a public route. 0 turns it off.
		 *
		 * @param int    $limit  Limit.
		 * @param string $action help, message, vote or search_log.
		 */
		$limit = (int) apply_filters( 'fx_docs_global_rate_limit', $limit, $action );
		if ( $limit <= 0 ) {
			return null;
		}

		$key   = 'fx_docs_rlg_' . $action . '_' . gmdate( 'YmdH' );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error( 'fx_docs_rate_limited', __( 'Too many requests. Please try again a little later.', 'flexium-docs' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS + 5 * MINUTE_IN_SECONDS );

		return null;
	}

	/**
	 * Fresh nonce of the public routes (GET /token).
	 */
	public static function token(): string {
		return wp_create_nonce( self::NONCE_ACTION );
	}

	/**
	 * Permission callback of public state-changing routes: the nonce the
	 * scripts fetch from GET /token (`nonce` param);
	 * `fx_docs_feedback_require_nonce` can turn the check off.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function check_nonce( WP_REST_Request $request ) {
		/**
		 * Filters whether the public feedback / search log routes require the page nonce.
		 *
		 * @param bool            $require Default true.
		 * @param WP_REST_Request $request Request.
		 */
		if ( ! apply_filters( 'fx_docs_feedback_require_nonce', true, $request ) ) {
			return true;
		}

		$nonce = (string) $request->get_param( 'nonce' );
		if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return true;
		}

		return new WP_Error( 'fx_docs_bad_nonce', __( 'The page has expired. Please reload it and try again.', 'flexium-docs' ), array( 'status' => 403 ) );
	}
}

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
 * Visitor hash, per-visitor rate limits and the page nonce check shared by
 * the feedback and search routes. No raw IP or user agent is ever stored.
 */
final class Visitor {

	public const NONCE_ACTION = 'fx_docs_feedback';

	/**
	 * Salted hash of the visitor (IP + user agent).
	 */
	public static function hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		/**
		 * Filters the visitor IP used for vote dedupe and rate limits (e.g. to
		 * read a trusted proxy header).
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'fx_docs_visitor_ip', $ip );

		return hash_hmac( 'sha256', $ip . '|' . $ua, wp_salt( 'nonce' ) );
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

		$visitor = '' !== $visitor ? $visitor : self::hash();
		$key     = 'fx_docs_rl_' . $action . '_' . substr( $visitor, 0, 32 );
		$count   = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return new WP_Error( 'fx_docs_rate_limited', __( 'Too many requests. Please try again a little later.', 'flexium-docs' ), array( 'status' => 429 ) );
		}

		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );

		return null;
	}

	/**
	 * Permission callback of public state-changing routes: the nonce printed
	 * on docs pages (`nonce` param). Cached pages older than the nonce
	 * lifetime fail; `fx_docs_feedback_require_nonce` can turn the check off.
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
